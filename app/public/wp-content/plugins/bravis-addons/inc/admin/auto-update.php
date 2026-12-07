<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Pxl_Auto_Updater {

    public function __construct() {
        add_filter( 'update_plugins_api.bravisthemes.com', [ $this, 'pxl_update_plugins_api' ], 10, 4 );
    }

    /**
     * Reserve the next check before HTTP, including failed requests.
     * A conditional database write lets only one concurrent caller proceed.
     * Options (not transients) keep the schedule through ordinary cache flushes.
     */
    private function reserve_check( $key ) {
        global $wpdb;

        $now = time();
        $next = $wpdb->get_var( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $key
        ) );

        if ( null === $next ) {
            // Spread adoption traffic instead of checking immediately on upgrade.
            add_option( $key, $now + wp_rand( 1, DAY_IN_SECONDS ), '', false );
            return false;
        }

        if ( ! ctype_digit( (string) $next ) || (int) $next > $now ) {
            return false;
        }

        $next_check = $now + 2 * DAY_IN_SECONDS + wp_rand( 0, DAY_IN_SECONDS );
        $reserved = $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            (string) $next_check,
            $key,
            (string) $next
        ) );

        if ( 1 !== $reserved ) {
            return false;
        }

        wp_cache_delete( $key, 'options' );
        return true;
    }

    public function pxl_update_plugins_api( $update, $plugin_data, $plugin_file, $locales ) {
        $cache_key = 'pxl_plugin_update_' . md5( $plugin_file );
        $last_key = $cache_key . '_last_success';
        $last_update = get_option( $last_key, false );

        // Carry forward metadata cached by the previous updater on upgrade.
        if ( false === $last_update ) {
            $last_update = get_site_transient( $cache_key );
            if ( is_array( $last_update ) && isset( $last_update['version'], $last_update['package'] ) ) {
                update_option( $last_key, $last_update, false );
            }
        }

        if ( is_array( $last_update ) && isset( $last_update['version'], $last_update['package'] ) ) {
            $update = $last_update;
        }

        if ( ! $this->reserve_check( $cache_key . '_next_check' ) ) {
            return $update;
        }

        // One HTTPS attempt only: no HTTP fallback or redirect requests.
        $raw_response = wp_remote_get(
            add_query_arg(
                array(
                    'action'      => 'pxl_get_update_plugins',
                    'plugin_file' => $plugin_file,
                ),
                'https://api.bravisthemes.com/'
            ),
            array(
                'timeout'             => 15,
                'redirection'         => 0,
                'limit_response_size' => 262144,
            )
        );

        if ( is_wp_error( $raw_response ) || 200 !== wp_remote_retrieve_response_code( $raw_response ) ) {
            return $update;
        }

        $response = json_decode( wp_remote_retrieve_body( $raw_response ), true );
        if ( ! is_array( $response ) || ! isset( $response[ $plugin_file ] ) || ! is_array( $response[ $plugin_file ] ) ) {
            return $update;
        }

        $metadata = $response[ $plugin_file ];
        if (
            ! isset( $metadata['version'], $metadata['package'] ) ||
            ! is_string( $metadata['version'] ) || '' === trim( $metadata['version'] ) ||
            ! is_string( $metadata['package'] )
        ) {
            return $update;
        }

        $update = array(
            'version' => $metadata['version'],
            'package' => $metadata['package'],
        );

        // Retain the last valid response while waiting or during an API outage.
        update_option( $last_key, $update, false );
        return $update;
    }
}

new Pxl_Auto_Updater();

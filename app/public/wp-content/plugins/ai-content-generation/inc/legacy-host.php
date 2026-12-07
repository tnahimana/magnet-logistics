<?php

/**
 * The licence and update servers moved, and installed copies of WP Wand Pro still call the old
 * addresses.
 *
 * They have moved twice. finestwp.co lapsed on 2026-09-18 and was not renewed, and the servers
 * answered on thefarhan.com; that name stopped resolving in November 2026, and since 2026-11-29
 * they answer on wpwand.com. Every Pro build up to and including 2.0.0 has https://tala.finestwp.co
 * written into it, and 2.1.0 has https://tala.thefarhan.com, for licence activation, deactivation,
 * the template catalogue and its own update check. The update package itself comes from the
 * update server, at the address the licence server hands back. Those copies can no longer reach
 * either server, which also means they can never be offered the Pro release that carries the new
 * address. Pro cannot run without this plugin, so this plugin is the one place that reaches every
 * one of them.
 *
 * What it does: when Pro is present, a request addressed to one of the old hosts is repeated
 * against its new one, byte for byte the same path, query and arguments, and the answer is handed
 * back to Pro. Nothing is downloaded or installed from here. Pro (or WordPress, for the package)
 * makes the call and handles the reply, exactly as before.
 *
 * Both Pro code paths go through wp_safe_remote_get(), measured on 1.3.05 (inc/tala.php) and
 * on 2.0.0 and 2.1.0 (src/License/TalaClient.php), so pre_http_request sees all of them.
 *
 * Old Pro caches a failed update check for a day (2.0.0 and 2.1.0 for an hour) and answers from
 * that without asking again, so the answer it cached before this file arrived is thrown away once
 * per new host (wpwand_reset_legacy_update_cache() below) and the Pro update shows on the next
 * admin page. The "Update now" link in the version notice clears it as well (wp-wand.php).
 *
 * Remove once no supported Pro release still carries an old address.
 *
 * @package WP_Wand
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WPWAND_LICENSE_HOST')) {
    define('WPWAND_LICENSE_HOST', 'tala.wpwand.com');
}

if (!defined('WPWAND_UPDATE_HOST')) {
    define('WPWAND_UPDATE_HOST', 'updates.wpwand.com');
}

if (!function_exists('wpwand_legacy_host_map')) {
    /**
     * Every host an installed Pro copy may still call, and where it answers now.
     *
     * @return array<string, string> Old host (lower case) => new host.
     */
    function wpwand_legacy_host_map()
    {
        return array(
            'tala.finestwp.co'      => WPWAND_LICENSE_HOST,
            'tala.thefarhan.com'    => WPWAND_LICENSE_HOST,
            'updates.finestwp.co'   => WPWAND_UPDATE_HOST,
            'updates.thefarhan.com' => WPWAND_UPDATE_HOST,
        );
    }
}

if (!function_exists('wpwand_reroute_legacy_license_host')) {
    /**
     * Repeat a request for an old licence or update host against its new one.
     *
     * @param false|array|WP_Error $pre  Short-circuit value; false means nobody has answered yet.
     * @param array                $args Request arguments, already parsed by WP_Http.
     * @param string               $url  Request URL.
     *
     * @return false|array|WP_Error
     */
    function wpwand_reroute_legacy_license_host($pre, $args, $url)
    {
        if (false !== $pre || !is_string($url)) {
            return $pre;
        }

        $map = wpwand_legacy_host_map();

        // The cheap test first: this runs for every outgoing request on the site.
        $named = false;
        foreach ($map as $old => $new) {
            if (false !== stripos($url, $old)) {
                $named = true;
                break;
            }
        }
        if (!$named) {
            return $pre;
        }

        // The host itself must match, not merely appear somewhere in the URL.
        $host = wp_parse_url($url, PHP_URL_HOST);
        $host = is_string($host) ? strtolower($host) : '';
        if (!isset($map[$host])) {
            return $pre;
        }

        $target = preg_replace(
            '#^https?://' . preg_quote($host, '#') . '#i',
            'https://' . $map[$host],
            $url,
            1
        );

        if (!is_string($target) || $target === $url) {
            return $pre;
        }

        return wp_safe_remote_request($target, is_array($args) ? $args : array());
    }
}

if (!function_exists('wpwand_reset_legacy_update_cache')) {
    /**
     * Throw away the update answer Pro cached while it could not reach the server.
     *
     * Updating this plugin was not enough on its own: wpwand.com took 2.1.1 on 2026-10-04, opened
     * plugins.php four times, and Pro went on answering from the failure it had cached half an
     * hour earlier. Nobody had clicked "Update now", and nothing told them to.
     *
     * Once per site and new host, and only with the reroute already in place, so the check Pro
     * makes next can succeed. The option holds the host it was done for, so the next move does it
     * again without a new option. If that check fails too, Pro caches it as it always has and this
     * does not run again for the same host.
     */
    function wpwand_reset_legacy_update_cache()
    {
        if (WPWAND_LICENSE_HOST === get_option('wpwand_legacy_update_cache_reset')) {
            return;
        }

        delete_transient('wpwand_pro_update');
        update_option('wpwand_legacy_update_cache_reset', WPWAND_LICENSE_HOST);
    }
}

/*
 * Only where Pro is installed: nothing else on a site calls those hosts. Every plugin file has
 * been included by plugins_loaded, so the check is reliable here, and priority 1 puts the
 * filter in place before Pro boots at 20.
 */
add_action('plugins_loaded', static function () {
    if (function_exists('wpwand_pro_init')) {
        add_filter('pre_http_request', 'wpwand_reroute_legacy_license_host', 10, 3);
        wpwand_reset_legacy_update_cache();
    }
}, 1);

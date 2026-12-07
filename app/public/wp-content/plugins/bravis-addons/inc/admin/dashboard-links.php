<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Central dashboard destinations. Set URLs here to override theme defaults.
 * An empty value preserves the theme URL. Support also accepts mailto: links.
 */
function bravis_addons_dashboard_links( $server_info ) {
    $links = array(
        'video_url'   => 'https://www.youtube.com/@casethemes',
        'support_url' => 'https://casethemes.net/support/',
        'ticket_url'  => 'https://support.casethemes.net/',
    );

    if ( ! is_array( $server_info ) ) {
        return $server_info;
    }

    foreach ( $links as $key => $url ) {
        $url = esc_url_raw( $url, array( 'https', 'http', 'mailto' ) );
        if ( '' !== $url ) {
            $server_info[ $key ] = $url;
        }
    }

    // Merlin builds Extras from docs_url/support_url in the theme config.
    // Override only the final wizard screen; keep other dashboard links intact.
    if ( bravis_addons_wizard_ready_request() ) {
        $server_info['docs_url'] = $links['support_url'];
        $server_info['support_url'] = $links['ticket_url'];
    }

    return $server_info;
}

function bravis_addons_wizard_ready_request() {
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    $step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
    return is_admin() && 'pxlart-setup' === $page && 'ready' === $step;
}

function bravis_addons_wizard_support_label( $translation, $text, $domain ) {
    if ( 'Get Theme Support' === $text && bravis_addons_wizard_ready_request() ) {
        return __( 'Submit a Ticket', 'pixelart-core' );
    }
    return $translation;
}
add_filter( 'gettext', 'bravis_addons_wizard_support_label', 20, 3 );

// Theme callbacks normally use priority 10; apply plugin destinations last.
add_filter( 'pxl_server_info', 'bravis_addons_dashboard_links', PHP_INT_MAX );

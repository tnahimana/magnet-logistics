<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Shared dashboard presentation for themes using the pxlart admin page. */
class Pxl_Addons_Dashboard {
    private $registered = false;
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register' ), PHP_INT_MAX );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), PHP_INT_MAX );
        add_filter( 'admin_body_class', array( $this, 'body_class' ) );
    }

    public function register() {
        global $wp_filter;
        $hook = 'toplevel_page_pxlart';
        $views = get_template_directory() . '/inc/admin/views/';
        if ( ! isset( $wp_filter[ $hook ] ) || ! is_readable( $views . 'admin-tabs.php' ) || ! is_readable( $views . 'admin-registration.php' ) ) {
            return;
        }

        // Replace only the known theme dashboard renderer, preserving other callbacks.
        foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $fn = $callback['function'];
                if ( is_array( $fn ) && is_object( $fn[0] ) && 'display' === $fn[1] && preg_match( '/_Admin_Dashboard$/i', get_class( $fn[0] ) ) ) {
                    $this->registered = true;
                    remove_action( $hook, $fn, $priority );
                    add_action( $hook, array( $this, 'render' ), $priority );
                    return;
                }
            }
        }
    }

    /** Resolve submenu hook names through WordPress: the prefix varies by theme. */
    private function is_dashboard_screen( $hook ) {
        return $this->registered && in_array( $hook, array(
            'toplevel_page_pxlart',
            get_plugin_page_hookname( 'pxlart-plugins', 'pxlart' ),
            get_plugin_page_hookname( 'pxlart-import-demos', 'pxlart' ),
        ), true );
    }

    public function body_class( $classes ) {
        $screen = get_current_screen();
        if ( $screen && $this->is_dashboard_screen( $screen->id ) ) {
            $classes .= ' pxl-addons-admin';
            if ( defined( 'DEV_MODE' ) && DEV_MODE ) {
                $classes .= ' pxl-addons-development';
            }
        }
        return $classes;
    }

    /** Load after the theme CSS across Dashboard, Install Plugins and Import Demo. */
    public function enqueue( $hook ) {
        if ( ! $this->is_dashboard_screen( $hook ) ) {
            return;
        }
        add_filter( 'gettext', array( $this, 'labels' ), 20, 3 );
        $dependencies = array( 'dashicons' );
        if ( wp_style_is( 'pxlart-dashboard', 'enqueued' ) ) {
            $dependencies[] = 'pxlart-dashboard';
        }
        $file = dirname( __DIR__, 2 ) . '/assets/css/dashboard.css';
        wp_enqueue_style( 'pxl-addons-dashboard', plugins_url( 'assets/css/dashboard.css', dirname( __DIR__, 2 ) . '/bravis-addons.php' ), $dependencies, (string) filemtime( $file ) );
        if ( 'toplevel_page_pxlart' === $hook ) {
            $script = dirname( __DIR__, 2 ) . '/assets/js/dashboard-promotion.js';
            wp_enqueue_script( 'pxl-addons-promotion', plugins_url( 'assets/js/dashboard-promotion.js', dirname( __DIR__, 2 ) . '/bravis-addons.php' ), array(), (string) filemtime( $script ), true );
        }
    }

    /** Normalize old labels only while rendering the theme's dashboard fragments. */
    public function labels( $translation, $text, $domain ) {
        if ( 'pixelart-core' === $domain ) {
            return $translation;
        }
        $labels = array(
            'Videos tutorial' => __( 'Video Tutorials', 'pixelart-core' ),
            'Support system'  => __( 'Support', 'pixelart-core' ),
            'Support System'  => __( 'Support', 'pixelart-core' ),
            'Documentations'  => __( 'Documentation', 'pixelart-core' ),
        );
        return isset( $labels[ $text ] ) ? $labels[ $text ] : $translation;
    }

    /** Use the ticket portal only inside the theme activation fragment. */
    public function registration_links( $links ) {
        if ( is_array( $links ) && ! empty( $links['ticket_url'] ) ) {
            $links['support_url'] = $links['ticket_url'];
        }
        return $links;
    }

    public static function limit_row( $label, $raw, $minimum, $kind, $unlimited_value = null ) {
        $raw = trim( (string) $raw );
        $unlimited = null !== $unlimited_value && (string) $unlimited_value === $raw;
        $valid = 'bytes' === $kind ? (bool) preg_match( '/^\d+(?:\.\d+)?\s*[KMGTP]?$/i', $raw ) : ctype_digit( $raw );
        $value = $valid ? ( 'bytes' === $kind ? wp_convert_hr_to_bytes( $raw ) : (int) $raw ) : 0;
        $format = static function( $number ) use ( $kind ) {
            if ( 'bytes' === $kind ) {
                return size_format( $number, 0 );
            }
            if ( 'seconds' === $kind ) {
                return sprintf( __( '%s seconds', 'pixelart-core' ), number_format_i18n( $number ) );
            }
            return number_format_i18n( $number );
        };
        return array(
            'label' => $label,
            'value' => $unlimited ? __( 'Unlimited', 'pixelart-core' ) : ( $valid ? $format( $value ) : __( 'Unavailable', 'pixelart-core' ) ),
            'recommended' => $format( $minimum ),
            'ok' => $unlimited || ( $valid && $value >= $minimum ),
        );
    }

    public function system_rows() {
        return array(
            self::limit_row( __( 'Upload limit', 'pixelart-core' ), wp_max_upload_size(), 64 * MB_IN_BYTES, 'bytes' ),
            self::limit_row( __( 'PHP memory limit', 'pixelart-core' ), ini_get( 'memory_limit' ), 256 * MB_IN_BYTES, 'bytes', -1 ),
            self::limit_row( __( 'Post size limit', 'pixelart-core' ), ini_get( 'post_max_size' ), 64 * MB_IN_BYTES, 'bytes', 0 ),
            self::limit_row( __( 'Execution time limit', 'pixelart-core' ), ini_get( 'max_execution_time' ), 360, 'seconds', 0 ),
            self::limit_row( __( 'Input variables limit', 'pixelart-core' ), ini_get( 'max_input_vars' ), 3000, 'number' ),
        );
    }

    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $views = get_template_directory() . '/inc/admin/views/';
        $links = apply_filters( 'pxl_server_info', array( 'video_url' => '', 'support_url' => '' ) );
        ?>
        <main><div class="pxl-dashboard-wrap pxl-addons-dashboard<?php echo ( defined( 'DEV_MODE' ) && DEV_MODE ) ? ' is-development' : ''; ?>">
            <?php
            add_filter( 'gettext', array( $this, 'labels' ), 20, 3 );
            try {
                include $views . 'admin-tabs.php';
            } finally {
                remove_filter( 'gettext', array( $this, 'labels' ), 20 );
            }
            ?>
            <div class="pxl-row">
                <div class="pxl-col pxl-col-4"><div class="pxl-dsb-box-wrap pxl-dsb-box featured-box">
                    <h4 class="pxl-dsb-title-heading"><?php esc_html_e( 'Theme Resources', 'pixelart-core' ); ?></h4>
                    <div class="pxl-iconbox"><div class="pxl-iconbox-contents">
                        <h6><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Plugin Updates', 'pixelart-core' ); ?></h6>
                        <p><?php esc_html_e( 'View available plugin updates in WordPress. Update checks run periodically; installation follows your WordPress settings.', 'pixelart-core' ); ?></p>
                        <a class="pxl-resource-action" href="<?php echo esc_url( admin_url( 'update-core.php' ) ); ?>"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'View Updates', 'pixelart-core' ); ?></a>
                    </div></div>
                    <div class="pxl-iconbox"><div class="pxl-iconbox-contents">
                        <h6><span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span><?php esc_html_e( 'Included Plugins', 'pixelart-core' ); ?></h6>
                        <p><?php esc_html_e( 'Install and manage the plugins provided with your theme.', 'pixelart-core' ); ?></p>
                        <a class="pxl-resource-action" href="<?php echo esc_url( admin_url( 'admin.php?page=pxlart-plugins' ) ); ?>"><span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span><?php esc_html_e( 'Manage Plugins', 'pixelart-core' ); ?></a>
                    </div></div>
                    <div class="pxl-iconbox"><div class="pxl-iconbox-contents">
                        <h6><span class="dashicons dashicons-welcome-learn-more" aria-hidden="true"></span><?php esc_html_e( 'Help & Tutorials', 'pixelart-core' ); ?></h6>
                        <div class="pxl-resource-actions">
                        <a class="pxl-resource-action" href="<?php echo esc_url( $links['video_url'] ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-video-alt3" aria-hidden="true"></span><?php esc_html_e( 'Video Tutorials', 'pixelart-core' ); ?></a>
                        <a class="pxl-resource-action" href="<?php echo esc_url( $links['support_url'] ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-sos" aria-hidden="true"></span><?php esc_html_e( 'Contact Support', 'pixelart-core' ); ?></a>
                        </div>
                    </div></div>
                </div></div>
                <div class="pxl-col pxl-col-4"><div class="pxl-dsb-box-wrap pxl-dsb-box activation-box">
                    <h4 class="pxl-dsb-title-heading"><?php esc_html_e( 'Theme Activation', 'pixelart-core' ); ?></h4>
                    <?php
                    add_filter( 'gettext', array( $this, 'labels' ), 20, 3 );
                    add_filter( 'pxl_server_info', array( $this, 'registration_links' ), PHP_INT_MAX );
                    try {
                        include $views . 'admin-registration.php';
                    } finally {
                        remove_filter( 'pxl_server_info', array( $this, 'registration_links' ), PHP_INT_MAX );
                        remove_filter( 'gettext', array( $this, 'labels' ), 20 );
                    }
                    ?>
                </div>
                    <?php include __DIR__ . '/dashboard-customization.php'; ?>
                </div>
                <div class="pxl-col pxl-col-4"><div class="pxl-dsb-box-wrap pxl-dsb-box system-info-box">
                    <h4 class="pxl-dsb-title-heading"><?php esc_html_e( 'System Status', 'pixelart-core' ); ?></h4>
                    <?php foreach ( $this->system_rows() as $row ) : ?>
                        <div class="pxl-iconbox">
                            <span class="pxl-icon-container"><span class="dashicons <?php echo $row['ok'] ? 'dashicons-yes' : 'dashicons-warning'; ?>" aria-hidden="true"></span></span>
                            <div class="pxl-iconbox-contents">
                                <strong><?php echo esc_html( $row['label'] . ': ' . $row['value'] ); ?></strong>
                                <p><?php echo esc_html( sprintf( __( 'Recommended: %s or higher', 'pixelart-core' ), $row['recommended'] ) ); ?></p>
                                <small class="<?php echo $row['ok'] ? 'screen-reader-text' : 'pxl-status-warning'; ?>"><?php echo esc_html( $row['ok'] ? __( 'Meets recommendation', 'pixelart-core' ) : __( 'Check hosting settings', 'pixelart-core' ) ); ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div></div>
            </div>
            <?php include __DIR__ . '/dashboard-promotion.php'; ?>
        </div></main>
        <?php
    }
}

new Pxl_Addons_Dashboard();

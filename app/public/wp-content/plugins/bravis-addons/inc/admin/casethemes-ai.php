<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Make CaseThemes AI available after a demo import without changing the theme. */
class Bravis_Addons_AI_Installer {
    private $plugin_file = 'casethemes-ai/casethemes-ai.php';

    public function __construct() {
        add_action( 'tgmpa_register', array( $this, 'register_plugin' ), 20 );
        add_action( 'pxl-import-finish', array( $this, 'mark_import_complete' ), 20 );
        add_action( 'admin_notices', array( $this, 'notice' ) );
        add_action( 'admin_init', array( $this, 'redirect_completed_setup' ), 5 );
        add_action( 'after_setup_theme', array( $this, 'allow_completed_setup_screen' ), 20 );
        add_action( 'admin_notices', array( $this, 'import_health_notice' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_import_reliability' ), PHP_INT_MAX );
        // Merlin prints its own admin document and can bypass admin_enqueue_scripts.
        add_action( 'admin_print_scripts', array( $this, 'enqueue_import_reliability' ), 0 );
        add_action( 'admin_print_styles', array( $this, 'enqueue_import_reliability' ), 0 );
    }

    private function is_completed_setup_request() {
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        return ! wp_doing_ajax() && current_user_can( 'manage_options' )
            && get_option( 'pxl_import_demo_id' ) && 'pxlart-setup' === $page
            && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
    }

    public function allow_completed_setup_screen() {
        $step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
        if ( ! $this->is_completed_setup_request() || 'ready' !== $step ) {
            return;
        }
        // Merlin retires itself after ready() saves this option. Allow its final
        // screen to render again without clearing the saved completion state.
        $slug = strtolower( preg_replace( '#[^a-zA-Z]#', '', wp_get_theme()->template ) );
        add_filter( 'option_merlin_' . $slug . '_completed', '__return_false' );
    }

    public function redirect_completed_setup() {
        if ( ! $this->is_completed_setup_request() ) {
            return;
        }
        $step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
        if ( 'ready' === $step ) {
            return;
        }
        wp_safe_redirect( admin_url( 'admin.php?page=pxlart-setup&step=ready' ) );
        exit;
    }

    public function register_plugin() {
        if ( ! get_option( 'pxl_import_demo_id' ) || ! function_exists( 'tgmpa' ) ) {
            return;
        }

        $package = 'https://api.bravisthemes.com/plugins/casethemes-ai.zip';

        tgmpa( array( array(
            'name'        => __( 'CaseThemes AI', 'pixelart-core' ),
            'slug'        => 'casethemes-ai',
            'source'      => $package,
            'required'    => false,
            'version'     => '1.0.0',
            'logo'        => PXL_URL . 'assets/img/casethemes-ai.png',
            'description' => __( 'Personalize imported demo content and images with AI while preserving the theme design.', 'pixelart-core' ),
        ) ) );
    }

    public function mark_import_complete() {
        if ( get_current_user_id() ) {
            update_user_meta( get_current_user_id(), 'pxl_show_casethemes_ai_notice', 1 );
        }
    }

    public function notice() {
        if ( ! current_user_can( 'install_plugins' ) || ! get_option( 'pxl_import_demo_id' ) ) {
            return;
        }
        if ( is_plugin_active( $this->plugin_file ) ) {
            delete_user_meta( get_current_user_id(), 'pxl_show_casethemes_ai_notice' );
            return;
        }
        if ( ! get_user_meta( get_current_user_id(), 'pxl_show_casethemes_ai_notice', true ) ) {
            return;
        }

        $url = admin_url( 'admin.php?page=pxlart-plugins' );
        printf(
            '<div class="notice notice-info is-dismissible"><p><strong>%1$s</strong> %2$s <a class="button button-primary" href="%3$s">%4$s</a></p></div>',
            esc_html__( 'Demo import completed.', 'pixelart-core' ),
            esc_html__( 'Install CaseThemes AI to personalize the imported website while preserving its design.', 'pixelart-core' ),
            esc_url( $url ),
            esc_html__( 'Install CaseThemes AI', 'pixelart-core' )
        );
    }

    public function enqueue_import_reliability( $hook = '' ) {
        $is_import_page = get_plugin_page_hookname( 'pxlart-import-demos', 'pxlart' ) === $hook;
        $is_setup_wizard = wp_script_is( 'merlin', 'enqueued' ) && wp_script_is( 'pxlart-admin', 'enqueued' );
        if ( ! $is_import_page && ! $is_setup_wizard ) {
            return;
        }
        $style = PXL_PATH . 'assets/css/import-reliability.css';
        wp_enqueue_style( 'pxl-import-reliability', PXL_URL . 'assets/css/import-reliability.css', array( 'pxlart-dashboard' ), (string) filemtime( $style ) );
        $file = PXL_PATH . 'assets/js/import-reliability.js';
        wp_enqueue_script( 'pxl-import-reliability', PXL_URL . 'assets/js/import-reliability.js', array( 'jquery' ), (string) filemtime( $file ), true );
        $server = apply_filters( 'pxl_server_info', array( 'api_url' => 'https://api.casethemes.net/' ) );
        wp_localize_script( 'pxl-import-reliability', 'pxlImportReliability', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'completedUrl' => admin_url( $is_setup_wizard ? 'admin.php?page=pxlart-setup&step=ready' : 'admin.php?page=pxlart' ),
            'demoBaseUrl' => esc_url_raw( trailingslashit( $server['api_url'] ) . 'demos/' . sanitize_key( apply_filters( 'pxl_demo_item_download', get_option( 'template' ) ) ) . '/' ),
            'maxUploadSize' => wp_max_upload_size(),
            'manualDownload' => __( 'Download demo ZIP', 'pixelart-core' ),
            'chooseZip' => __( 'Choose a demo ZIP file before uploading.', 'pixelart-core' ),
            'uploadTooLarge' => __( 'The ZIP exceeds the server upload limit.', 'pixelart-core' ),
            'uploadFailed' => __( 'The demo ZIP could not be uploaded or extracted. Check the file and try again.', 'pixelart-core' ),
            'nonce'   => wp_create_nonce( 'pxl_demo_import' ),
            'failed'  => __( 'Import stopped because this step failed.', 'pixelart-core' ),
            'retry'   => __( 'Retry this step', 'pixelart-core' ),
            'done'    => __( 'Demo imported successfully.', 'pixelart-core' ),
            'select'  => __( 'Select at least one demo component to import.', 'pixelart-core' ),
            'downloadFailed' => __( 'The demo package could not be downloaded. Close this message and select the demo to retry.', 'pixelart-core' ),
            'sessionExpired' => __( 'The import session expired or access was denied. Reload this page and try again.', 'pixelart-core' ),
        ) );
    }

    public function import_health_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $health = get_option( 'pxl_import_health' );
        if ( ! is_array( $health ) || 'warning' !== ($health['status'] ?? '') || empty($health['warnings']) || time() - absint($health['checked_at'] ?? 0) > DAY_IN_SECONDS ) {
            return;
        }
        echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Demo import completed with checks to review:', 'pixelart-core' ) . '</strong></p><ul>';
        foreach ( $health['warnings'] as $warning ) {
            echo '<li>' . esc_html( $warning ) . '</li>';
        }
        echo '</ul></div>';
    }
}

new Bravis_Addons_AI_Installer();

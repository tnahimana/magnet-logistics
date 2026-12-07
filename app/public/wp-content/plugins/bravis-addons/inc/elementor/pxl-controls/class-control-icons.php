<?php
/**
 * Elementor Case Themes icon picker control.
 *
 * IMPORTANT:
 * Font Awesome icon JSON files are read directly from the local filesystem.
 * Do not change fetchJson to PXL_URL, otherwise it may create internal
 * HTTP loopback requests to the demo site/server.
 *
 * @since 1.0.0
 */

use Elementor\Icons_Manager;

class Pxltheme_Core_Icons_Control extends \Elementor\Base_Data_Control {

    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct();

        $awesome_pro_support = apply_filters( 'pxl_support_awesome_pro', true );

        if ( $awesome_pro_support ) {
            wp_enqueue_style( 'font-awesome-pro' );
        } else {
            wp_enqueue_style(
                'font-awesome',
                ELEMENTOR_ASSETS_URL . 'lib/font-awesome/css/all.min.css',
                array(),
                '5.15.3'
            );
        }
    }

    /**
     * Get control type.
     *
     * @return string
     */
    public function get_type() {
        return 'pxl_icons';
    }

    /**
     * Enqueue control scripts and styles.
     */
    public function enqueue() {

        wp_enqueue_style(
            'jquery.fonticonpicker.min.css',
            PXL_URL . 'assets/libs/iconpicker/css/jquery.fonticonpicker.min.css',
            array(),
            '1.0.0'
        );

        wp_enqueue_style(
            'jquery.fonticonpicker.grey.min.css',
            PXL_URL . 'assets/libs/iconpicker/themes/grey-theme/jquery.fonticonpicker.grey.min.css',
            array(),
            '1.0.0'
        );

        wp_enqueue_script(
            'jquery.fonticonpicker.js',
            PXL_URL . 'assets/libs/iconpicker/jquery.fonticonpicker.min.js',
            array( 'jquery' ),
            '1.0.0',
            true
        );

        wp_enqueue_script(
            'pxl_icons-control',
            PXL_URL . 'assets/libs/iconpicker/pxl-iconpicker.js',
            array( 'jquery', 'jquery.fonticonpicker.js' ),
            '1.0.0',
            true
        );

        $awesome_pro_support = apply_filters( 'pxl_support_awesome_pro', true );

        if ( $awesome_pro_support ) {
            wp_enqueue_style( 'font-awesome-pro' );
        } else {
            wp_enqueue_style(
                'font-awesome',
                ELEMENTOR_ASSETS_URL . 'lib/font-awesome/css/all.min.css',
                array(),
                '5.15.3'
            );
        }
    }

    /**
     * Get control default settings.
     *
     * @return array
     */
    protected function get_default_settings() {
        return array(
            'label_block' => true,
            'options'     => $this->get_fontawesome_icons(),
        );
    }

    /**
     * Render control output in Elementor editor.
     */
    public function content_template() {

        $control_uid = $this->get_control_uid();
        ?>

        <div class="elementor-control-field">

            <# if ( data.label ) { #>
                <label
                    for="<?php echo esc_attr( $control_uid ); ?>"
                    class="elementor-control-title"
                >
                    {{{ data.label }}}
                </label>
            <# } #>

            <div class="elementor-control-input-wrapper">

                <textarea
                    id="<?php echo esc_attr( $control_uid ); ?>"
                    class="elementor-control-tag-area"
                    data-setting="{{ data.name }}"
                    style="display: none;"
                ></textarea>

                <div class="pxl-group">

                    <#
                    var template = '';

                    template += '<div class="pxl-group-item" style="border: 1px solid #ccc; padding: 10px; margin-bottom: 10px; position: relative;">';

                    template += '<a class="pxl-group-delete" href="#" style="position: absolute; z-index: 9; right: 10px; top: 8px;">&times;</a>';

                    template += '<div class="elementor-control elementor-label-block">';
                    template += '<div class="elementor-control-content">';
                    template += '<div class="elementor-control-field">';
                    template += '<label class="elementor-control-title"><?php esc_html_e( 'Icon', PXL_TEXT_DOMAIN ); ?></label>';
                    template += '<div class="elementor-control-input-wrapper">';

                    template += '<select class="elementor-control-tag-area pxl-iconpicker">';

                    template += '<option value=""><?php esc_html_e( 'No Icons', PXL_TEXT_DOMAIN ); ?></option>';

                    _.each( data.options, function( icons, group ) {

                        template += '<optgroup label="' + group + '">';

                        _.each( icons, function( icon ) {

                            var icon_class = _.keys( icon )[0];
                            var icon_name  = _.values( icon )[0];

                            template += '<option value="' + icon_class + '">';
                            template += icon_name;
                            template += '</option>';
                        } );

                        template += '</optgroup>';
                    } );

                    template += '</select>';

                    template += '</div>';
                    template += '</div>';
                    template += '</div>';
                    template += '</div>';

                    template += '<div class="elementor-control elementor-label-block">';
                    template += '<div class="elementor-control-content">';
                    template += '<div class="elementor-control-field">';
                    template += '<label class="elementor-control-title"><?php esc_html_e( 'Url', PXL_TEXT_DOMAIN ); ?></label>';
                    template += '<div class="elementor-control-input-wrapper">';
                    template += '<input type="url" class="elementor-control-tag-area elementor-input pxl-url-input" />';
                    template += '</div>';
                    template += '</div>';
                    template += '</div>';
                    template += '</div>';

                    template += '</div>';
                    #>

                    <textarea class="pxl-template" style="display: none;">{{{ template }}}</textarea>

                    <#
                    var values = [];

                    if ( data.controlValue ) {
                        try {
                            values = JSON.parse( data.controlValue );
                        } catch ( error ) {
                            values = [];
                        }
                    }

                    if ( values && values.length ) {

                        _.each( values, function( item ) {

                            var icon_val = item.icon || '';
                            var url_val  = item.url || '';
                    #>

                        <div
                            class="pxl-group-item"
                            style="border: 1px solid #ccc; padding: 10px; margin-bottom: 10px; position: relative;"
                        >

                            <a
                                class="pxl-group-delete"
                                href="#"
                                style="position: absolute; z-index: 9; right: 10px; top: 8px;"
                            >&times;</a>

                            <div class="elementor-control elementor-label-block">
                                <div class="elementor-control-content">
                                    <div class="elementor-control-field">

                                        <label class="elementor-control-title">
                                            <?php esc_html_e( 'Icon', PXL_TEXT_DOMAIN ); ?>
                                        </label>

                                        <div class="elementor-control-input-wrapper">

                                            <select class="elementor-control-tag-area pxl-iconpicker">

                                                <option value="" <# if ( icon_val === '' ) { #>selected<# } #>>
                                                    <?php esc_html_e( 'No Icons', PXL_TEXT_DOMAIN ); ?>
                                                </option>

                                                <#
                                                _.each( data.options, function( icons, group ) {
                                                #>

                                                    <optgroup label="{{ group }}">

                                                        <#
                                                        _.each( icons, function( icon ) {

                                                            var icon_class = _.keys( icon )[0];
                                                            var icon_name  = _.values( icon )[0];
                                                        #>

                                                            <option
                                                                value="{{ icon_class }}"
                                                                <# if ( icon_class === icon_val ) { #>selected<# } #>
                                                            >
                                                                {{{ icon_name }}}
                                                            </option>

                                                        <#
                                                        } );
                                                        #>

                                                    </optgroup>

                                                <#
                                                } );
                                                #>

                                            </select>

                                        </div>

                                    </div>
                                </div>
                            </div>

                            <div class="elementor-control elementor-label-block">
                                <div class="elementor-control-content">
                                    <div class="elementor-control-field">

                                        <label class="elementor-control-title">
                                            <?php esc_html_e( 'Url', PXL_TEXT_DOMAIN ); ?>
                                        </label>

                                        <div class="elementor-control-input-wrapper">

                                            <input
                                                type="url"
                                                class="elementor-control-tag-area elementor-input pxl-url-input"
                                                value="{{ url_val }}"
                                            />

                                        </div>

                                    </div>
                                </div>
                            </div>

                        </div>

                    <#
                        } );
                    }
                    #>

                </div>

                <div class="pxl-group-actions" style="text-align: center;">

                    <button
                        class="elementor-button elementor-button-default pxl-group-add"
                        type="button"
                    >
                        <i class="eicon-plus" aria-hidden="true"></i>
                        <span><?php esc_html_e( 'Add Item', PXL_TEXT_DOMAIN ); ?></span>
                    </button>

                </div>

            </div>

        </div>

        <# if ( data.description ) { #>
            <div class="elementor-control-field-description">
                {{{ data.description }}}
            </div>
        <# } #>

        <?php
    }

    /**
     * Get Font Awesome icons.
     *
     * IMPORTANT:
     * Read icon JSON directly from local disk.
     * This prevents internal HTTP loopback requests such as:
     * demo.casethemes.net -> HTTP -> case-addons assets.
     *
     * @return array
     */
    public function get_fontawesome_icons() {

        global $wp_filesystem;

        $icons = array();

        $icons_tabs = Icons_Manager::get_icon_manager_tabs();

        $awesome_pro_support = apply_filters(
            'pxl_support_awesome_pro',
            false
        );

        $theme_url  = get_template_directory_uri();
        $theme_path = get_template_directory();

        foreach ( $icons_tabs as $key => $value ) {

            if ( empty( $value['fetchJson'] ) ) {
                continue;
            }

            $fetch_json = $value['fetchJson'];

            /*
             * ============================================================
             * CASE 1: Font Awesome Pro
             * ============================================================
             *
             * IMPORTANT:
             * Use PXL_PATH, which is a LOCAL SERVER PATH.
             *
             * Do NOT use PXL_URL here.
             *
             * PXL_URL:
             * https://demo.casethemes.net/.../regular.js
             *
             * PXL_PATH:
             * /home/.../wp-content/plugins/case-addons/.../regular.js
             *
             * The second option reads directly from disk and does not
             * create an HTTP request or PHP process.
             */

            if ( $awesome_pro_support ) {

                if ( strpos( $fetch_json, 'solid.js' ) !== false ) {
                    $fetch_json = PXL_PATH . 'assets/libs/font-awesome-pro/solid.js';
                } elseif ( strpos( $fetch_json, 'regular.js' ) !== false ) {
                    $fetch_json = PXL_PATH . 'assets/libs/font-awesome-pro/regular.js';
                } elseif ( strpos( $fetch_json, 'brands.js' ) !== false ) {
                    $fetch_json = PXL_PATH . 'assets/libs/font-awesome-pro/brands.js';
                } elseif ( strpos( $fetch_json, 'light.js' ) !== false ) {
                    $fetch_json = PXL_PATH . 'assets/libs/font-awesome-pro/light.js';
                } elseif ( strpos( $fetch_json, 'duotone.js' ) !== false ) {
                    $fetch_json = PXL_PATH . 'assets/libs/font-awesome-pro/duotone.js';
                } elseif ( strpos( $fetch_json, 'thin.js' ) !== false ) {
                    $fetch_json = PXL_PATH . 'assets/libs/font-awesome-pro/thin.js';
                }

            /*
             * ============================================================
             * CASE 2: Normal Elementor Font Awesome
             * ============================================================
             */

            } else {

                if ( strpos( $fetch_json, 'regular.js' ) !== false ) {
                    $fetch_json = ELEMENTOR_ASSETS_PATH . 'lib/font-awesome/js/regular.js';
                } elseif ( strpos( $fetch_json, 'solid.js' ) !== false ) {
                    $fetch_json = ELEMENTOR_ASSETS_PATH . 'lib/font-awesome/js/solid.js';
                } elseif ( strpos( $fetch_json, 'brands.js' ) !== false ) {
                    $fetch_json = ELEMENTOR_ASSETS_PATH . 'lib/font-awesome/js/brands.js';
                }

            }

            /*
             * Convert theme URL to local theme directory path.
             *
             * Example:
             * https://example.com/wp-content/themes/my-theme/file.js
             *
             * becomes:
             *
             * /home/.../wp-content/themes/my-theme/file.js
             */

            if (
                ! empty( $theme_url ) &&
                strpos( $fetch_json, $theme_url ) !== false
            ) {
                $fetch_json = str_replace(
                    $theme_url,
                    $theme_path,
                    $fetch_json
                );
            }

            /*
             * Read JSON directly from local disk.
             */

            $file_contents = '';

            if ( ! empty( $fetch_json ) && file_exists( $fetch_json ) ) {

                /*
                 * Use WP_Filesystem if available.
                 */
                if (
                    isset( $wp_filesystem ) &&
                    is_object( $wp_filesystem )
                ) {
                    $file_contents = $wp_filesystem->get_contents( $fetch_json );
                }

                /*
                 * Fallback to direct local filesystem read.
                 */
                if ( empty( $file_contents ) ) {
                    $file_contents = @file_get_contents( $fetch_json );
                }
            }

            if ( empty( $file_contents ) ) {
                continue;
            }

            $file_content = json_decode(
                $file_contents,
                true
            );

            if (
                empty( $file_content ) ||
                empty( $file_content['icons'] ) ||
                ! is_array( $file_content['icons'] )
            ) {
                continue;
            }

            $icon_arr = array();

            foreach ( $file_content['icons'] as $ico ) {

                if ( empty( $ico ) ) {
                    continue;
                }

                $icon_arr[] = array(
                    $value['displayPrefix'] . ' ' . $value['prefix'] . $ico
                    =>
                    str_replace(
                        array( '-', '_' ),
                        ' ',
                        $ico
                    ),
                );
            }

            if ( ! empty( $icon_arr ) ) {
                $icons[ $value['label'] ] = $icon_arr;
            }
        }

        return $icons;
    }
}
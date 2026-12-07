<?php 
$logo_m = loraic()->get_theme_opt( 'logo_m', ['url' => get_template_directory_uri().'/assets/img/logo.png', 'id' => '' ] );
$p_menu = loraic()->get_page_opt('p_menu');
$sticky_scroll = loraic()->get_opt('sticky_scroll');
$pm_menu = loraic()->get_theme_opt('pm_menu');
$header_layout = loraic()->get_opt('header_layout');
$post_header = get_post($header_layout);
$header_type = get_post_meta( $post_header->ID, 'header_type', true );
$mobile_style = loraic()->get_theme_opt('mobile_style');
$mobile_display = loraic()->get_opt('mobile_display');
$show_cart = loraic()->get_opt('show_cart');
?>
<header id="pxl-header-elementor" class="is-sticky"> 
    <?php if(isset($args['header_layout']) && $args['header_layout'] > 0) : ?>
        <div class="pxl-header-elementor-main <?php echo esc_attr($header_type); ?>">
            <div class="pxl-header-content">
                <div class="row">
                    <div class="col-12">
                        <?php echo Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $args['header_layout']); ?>
                    </div> 
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php if(isset($args['header_layout_sticky']) && $args['header_layout_sticky'] > 0) : ?>
        <div class="pxl-header-elementor-sticky pxl-onepage-sticky <?php echo esc_attr($sticky_scroll); ?>">
            <div class="container">
                <div class="row">
                    <div class="col-12">
                        <?php echo Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $args['header_layout_sticky']); ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php if($mobile_display == 'show') : ?>
        <div id="pxl-header-mobile" class="style-<?php echo esc_attr($mobile_style); ?>">
            <div id="pxl-header-main" class="pxl-header-main">
                <div class="container">
                    <div class="row">
                        <div class="pxl-header-branding">
                            <?php
                            if ($logo_m['url']) {
                                printf(
                                    '<a href="%1$s" title="%2$s" rel="home"><img src="%3$s" alt="%2$s"/></a>',
                                    esc_url( home_url( '/' ) ),
                                    esc_attr( get_bloginfo( 'name' ) ),
                                    esc_url( $logo_m['url'] )
                                );
                            }
                            ?>
                        </div>
                        <div class="pxl-header-menu">
                            <div class="pxl-header-menu-scroll">
                                <div class="pxl-menu-close pxl-hide-xl pxl-close"></div>
                                <div class="pxl-logo-mobile pxl-hide-xl">
                                    <?php
                                    if ($logo_m['url']) {
                                        printf(
                                            '<a href="%1$s" title="%2$s" rel="home"><img src="%3$s" alt="%2$s"/></a>',
                                            esc_url( home_url( '/' ) ),
                                            esc_attr( get_bloginfo( 'name' ) ),
                                            esc_url( $logo_m['url'] )
                                        );
                                    }
                                    ?>
                                </div>
                                <?php loraic_header_mobile_search_form(); ?>
                                <nav class="pxl-header-nav">
                                    <?php 
                                    if ( has_nav_menu( 'primary' ) )
                                    {
                                        $attr_menu = array(
                                            'theme_location' => 'primary',
                                            'container'  => '',
                                            'menu_id'    => '',
                                            'menu_class' => 'pxl-menu-primary clearfix',
                                            'link_before'     => '<span>',
                                            'link_after'      => '</span>',
                                            'walker'         => class_exists( 'PXL_Mega_Menu_Walker' ) ? new PXL_Mega_Menu_Walker : '',
                                        );
                                        if(isset($pm_menu) && !empty($pm_menu)) {
                                            $attr_menu['menu'] = $pm_menu;
                                            if(isset($p_menu) && !empty($p_menu) && ($p_menu) != '-1') {
                                                $attr_menu['menu'] = $p_menu;
                                            }
                                        }
                                        wp_nav_menu( $attr_menu );
                                    } else { ?>
                                        <ul class="pxl-menu-primary">
                                            <?php wp_list_pages( array(
                                                'depth'        => 0,
                                                'show_date'    => '',
                                                'date_format'  => get_option( 'date_format' ),
                                                'child_of'     => 0,
                                                'exclude'      => '',
                                                'title_li'     => '',
                                                'echo'         => 1,
                                                'authors'      => '',
                                                'sort_column'  => 'menu_order, post_title',
                                                'link_before'  => '',
                                                'link_after'   => '',
                                                'item_spacing' => 'preserve',
                                                'walker'       => '',
                                            ) ); ?>
                                        </ul>
                                    <?php }
                                    ?>
                                </nav>
                            </div>
                        </div>
                        <div class="pxl-header-menu-backdrop"></div>
                    </div>
                </div>
                <?php if($show_cart == 'show' && class_exists( 'Woocommerce' )) { ?>
                    <div class="pxl-cart-sidebar-button">
                        <i class="fas fa-shopping-cart"></i>
                        <?php if(class_exists('Woocommerce')) : ?>
                            <span class="pxl_cart_counter"><?php echo sprintf (_n( '%d', '%d', WC()->cart->cart_contents_count, 'loraic' ), WC()->cart->cart_contents_count ); ?></span>
                        <?php endif; ?>
                    </div>
                <?php  
                add_action( 'pxl_anchor_target', 'loraic_hook_anchor_cart'); }?>
                <div id="pxl-nav-mobile">
                    <div class="pxl-nav-mobile-button"><span></span></div>
                </div> 
            </div>
        </div>
    <?php endif; ?>
</header>
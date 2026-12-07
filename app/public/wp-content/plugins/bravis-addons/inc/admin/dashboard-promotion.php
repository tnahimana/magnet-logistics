<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$config = require __DIR__ . '/dashboard-products.php';
if ( empty( $config['enabled'] ) ) { return; }
$products = isset( $config['products'] ) && is_array( $config['products'] ) ? $config['products'] : array();
$image_dir = dirname( __DIR__, 2 ) . '/assets/images/products/';
?>
<details class="pxl-promo" open data-storage-key="pxl-promo-<?php echo (int) get_current_user_id(); ?>">
    <summary><?php esc_html_e( 'Discover more from CaseThemes', 'pixelart-core' ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
<?php if ( ! empty( $config['membership']['enabled'] ) ) : $membership = $config['membership']; ?>
    <div class="pxl-promo-membership">
        <span class="dashicons dashicons-awards" aria-hidden="true"></span>
        <div class="pxl-promo-membership-copy">
            <span class="pxl-promo-eyebrow"><?php echo esc_html( $membership['eyebrow'] ); ?></span>
            <h3><?php echo esc_html( $membership['title'] ); ?></h3>
            <p><?php echo esc_html( $membership['description'] ); ?></p>
        </div>
        <?php if ( ! empty( $membership['url'] ) && esc_url( $membership['url'], array( 'https', 'http' ) ) ) : ?>
            <a class="pxl-promo-action" href="<?php echo esc_url( $membership['url'], array( 'https', 'http' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $membership['button_label'] ); ?><span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span></a>
        <?php endif; ?>
    </div>
<?php endif; ?>
    <div class="pxl-promo-banner">
        <div><span class="pxl-promo-eyebrow"><?php echo esc_html( $config['eyebrow'] ); ?></span>
            <h2><?php echo esc_html( $config['title'] ); ?></h2>
            <p><?php echo esc_html( $config['description'] ); ?></p>
        </div>
        <?php if ( ! empty( $config['button_url'] ) && esc_url( $config['button_url'], array( 'https', 'http' ) ) ) : ?>
            <a class="pxl-promo-action" href="<?php echo esc_url( $config['button_url'], array( 'https', 'http' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $config['button_label'] ); ?><span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span></a>
        <?php endif; ?>
    </div>
    <?php if ( $products ) : ?><div class="pxl-promo-grid">
    <?php foreach ( $products as $product ) :
        if ( ! is_array( $product ) ) { continue; }
        $product = array_merge( array( 'title' => '', 'description' => '', 'badge' => '', 'image' => '', 'url' => '', 'button_label' => 'Explore Collection' ), $product );
        if ( '' === trim( $product['title'] ) ) { continue; }
        // Only local raster images; never load remote image URLs from this config.
        $image = basename( $product['image'] );
        $has_image = $image && preg_match( '/\.(png|jpe?g|webp|gif)$/i', $image ) && is_file( $image_dir . $image );
        $url = esc_url( $product['url'], array( 'https', 'http' ) );
        ?>
        <article class="pxl-promo-card">
            <?php if ( $url ) : ?><a class="pxl-promo-image-link" href="<?php echo $url; ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $product['title'] ); ?>"><?php endif; ?>
            <?php if ( $has_image ) : ?>
                <img class="pxl-promo-image" src="<?php echo esc_url( plugins_url( 'assets/images/products/' . rawurlencode( $image ), dirname( __DIR__, 2 ) . '/bravis-addons.php' ) ); ?>" alt="<?php echo esc_attr( $product['title'] ); ?>" loading="lazy" width="800" height="500">
            <?php else : ?>
                <div class="pxl-promo-placeholder" aria-hidden="true"><span class="dashicons dashicons-format-image"></span><span>CASETHEMES</span></div>
            <?php endif; ?>
            <?php if ( $url ) : ?></a><?php endif; ?>
            <div class="pxl-promo-card-content">
                <?php if ( $product['badge'] ) : ?><span class="pxl-promo-badge"><?php echo esc_html( $product['badge'] ); ?></span><?php endif; ?>
                <h3><?php if ( $url ) : ?><a class="pxl-promo-title-link" href="<?php echo $url; ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?><?php echo esc_html( $product['title'] ); ?><?php if ( $url ) : ?></a><?php endif; ?></h3>
                <p><?php echo esc_html( $product['description'] ); ?></p>
                <?php if ( $url ) : ?><a href="<?php echo $url; ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $product['button_label'] ); ?> <span aria-hidden="true">&rarr;</span></a><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div><?php endif; ?>

</details>

<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$marketing = require __DIR__ . '/dashboard-products.php';
$service = isset( $marketing['customization'] ) ? $marketing['customization'] : array();
if ( empty( $service['enabled'] ) ) { return; }
?>
<section class="pxl-customization-card" aria-labelledby="pxl-customization-title">
    <div class="pxl-customization-heading">
        <span class="pxl-customization-icon"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span></span>
        <h3 id="pxl-customization-title"><?php echo esc_html( $service['title'] ); ?></h3>
    </div>
    <p><?php echo esc_html( $service['description'] ); ?></p>
    <?php $service_url = esc_url( $service['url'], array( 'https', 'http' ) ); if ( $service_url ) : ?>
    <a class="pxl-customization-action" href="<?php echo $service_url; ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $service['button_label'] ); ?><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
    <?php endif; ?>
    <small><?php echo esc_html( $service['note'] ); ?></small>
</section>

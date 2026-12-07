<?php
/**
 * Plugin Name: Magnet Logistics Redirects
 * Description: Handles custom URL redirects for Magnet Logistics.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'template_redirect', function() {
	$request_path = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
	$redirects = array(
		'service-3'        => '/services/',
		'contact-us-2'     => '/contact-us/',
		'contact-us-1'     => '/contact-us/',
		'blog-grid'        => '/news/',
		'blog'             => '/news/',
		'compary-history'                                 => '/company-history/',
		'get-a-quote-form'                                => '/request-a-quote/',
		'service/maritime-freight-transportation'         => '/service/sea-freight-forwarding/',
		'service/maritime-freight-forwarding'             => '/service/sea-freight-forwarding/',
		'service/maritine-freight-forwarding'             => '/service/sea-freight-forwarding/',
		'service/maritime-transport-with-global-ship-tracking' => '/service/sea-freight-forwarding/',
		'maritime-freight-transportation'                 => '/service/sea-freight-forwarding/',
		'maritime-freight-forwarding'                     => '/service/sea-freight-forwarding/',
		'maritine-freight-forwarding'                     => '/service/sea-freight-forwarding/',
		'service/land-freight-transportation-2'           => '/service/land-freight-transportation/',
		'service/land-transport-truck-freight-services'   => '/service/land-freight-transportation/',
		'land-freight-transportation'                     => '/service/land-freight-transportation/',
		'land-freight-transportation-2'                   => '/service/land-freight-transportation/',
		'service/shipment-of-goods-through-an-air-carrier'   => '/service/international-air-shipping/',
		'service/shipment-of-goods-through-an-air-carrier-2' => '/service/international-air-shipping/',
		'shipment-of-goods-through-an-air-carrier'           => '/service/international-air-shipping/',
		'shipment-of-goods-through-an-air-carrier-2'         => '/service/international-air-shipping/',
	);
	if ( isset( $redirects[ $request_path ] ) ) {
		wp_redirect( home_url( $redirects[ $request_path ] ), 301 );
		exit;
	}
}, 1 );

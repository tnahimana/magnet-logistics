<?php
/**
 * Dashboard marketing content. Edit here, then release the updated plugin.
 * Images: place local JPG/PNG/WebP files in assets/images/products/ and enter the filename.
 * Empty URL = no collection button. Remove an item to hide its card; reorder to change order.
 * Configure collection URLs and images before distribution. No remote feed or background requests.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
return array(
    'enabled' => true,
    'eyebrow' => 'CASETHEMES COLLECTIONS',
    'title' => 'Build your next project with CaseThemes',
    'description' => 'Discover WordPress themes for your next website.',
    'button_label' => 'Explore Themes',
    'button_url' => 'https://casethemes.net/',
    // Independent of the collection section's enabled setting.
    'customization' => array(
        'enabled' => true,
        'title' => 'Need help customizing your website?',
        'description' => 'Get professional help with theme setup, design changes, WooCommerce and performance optimization.',
        'button_label' => 'Explore Customization Services',
        'url' => 'https://casethemes.net/customization/',
        'note' => 'Optional paid services.',
    ),
    'membership' => array(
        'enabled' => true,
        'eyebrow' => 'ALL ACCESS MEMBERSHIP',
        'title' => 'More possibilities for your next projects',
        'description' => 'Explore the CaseThemes collection with an All Access membership. Find the plan that fits your projects.',
        'button_label' => 'Explore Membership',
        'url' => 'https://casethemes.net/all-access/',
    ),
    'products' => array(
        array( 'title' => 'Featured', 'description' => 'Explore standout WordPress themes for your next project.', 'badge' => '', 'image' => 'collection-featured-v2.webp', 'url' => 'https://casethemes.net/#section-featured-themes', 'button_label' => 'Explore Collection' ),
        array( 'title' => 'New Releases', 'description' => 'Discover the latest additions to our WordPress theme collection.', 'badge' => '', 'image' => 'collection-new-release-v2.webp', 'url' => 'https://casethemes.net/wordpress-themes/', 'button_label' => 'Explore Collection' ),
        array( 'title' => 'Business Themes', 'description' => 'Explore WordPress themes for businesses, consultants and professional services.', 'badge' => '', 'image' => 'collection-selected-v2.webp', 'url' => 'https://casethemes.net/product-category/business/', 'button_label' => 'Explore Collection' ),
    ),
);

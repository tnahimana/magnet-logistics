<?php

class PxlArrowCarousel_Widget extends Pxltheme_Core_Widget_Base{
    protected $name = 'pxl_arrow_carousel';
    protected $title = 'BR Nav Carousel';
    protected $icon = 'eicon-animation';
    protected $categories = array( 'pxltheme-core' );
    protected $params = '{"sections":[{"name":"style_section","label":"Style","tab":"content","controls":[{"name":"style","label":"Style","type":"select","options":{"style-1":"Style 1","style-2":"Style 2"},"default":"style-1"},{"name":"color","label":"Color","type":"color","selectors":{"{{WRAPPER}} .pxl-navigation-arrow":"border-color: {{VALUE}} !important;","{{WRAPPER}} .pxl-navigation-arrow svg path":"stroke: {{VALUE}} !important;"}},{"name":"color_hover","label":"Color Hover","type":"color","selectors":{"{{WRAPPER}} .pxl-navigation-arrow:hover ":"color: {{VALUE}} !important;","{{WRAPPER}} .pxl-navigation-arrow:hover svg path":"stroke: {{VALUE}} !important;"}},{"name":"bg_color","label":"Background Color","type":"color","selectors":{"{{WRAPPER}} .pxl-navigation-arrow ":"background-color: {{VALUE}} !important;border-color: {{VALUE}} !important;"}},{"name":"bg_color_hv","label":"Background Color Hover","type":"color","selectors":{"{{WRAPPER}} .pxl-navigation-arrow:hover ":"background-color: {{VALUE}} !important;","{{WRAPPER}} .pxl-navigation-arrow:hover":"border-color: {{VALUE}} !important;"}},{"name":"fs_ic","label":"Font Size Icon","type":"slider","control_type":"responsive","size_units":["px"],"range":{"px":{"min":0,"max":300}},"selectors":{"{{WRAPPER}} .pxl-navigation-arrow":"font-size: {{SIZE}}{{UNIT}};"}},{"name":"bs_ic","label":"Box Size","type":"slider","control_type":"responsive","size_units":["px"],"range":{"px":{"min":0,"max":300}},"selectors":{"{{WRAPPER}} .pxl-navigation-arrow":"width: {{SIZE}}{{UNIT}} !important; height: {{SIZE}}{{UNIT}} !important;"}}]}]}';
    protected $styles = array(  );
    protected $scripts = array(  );
}
<?php

class PxlShowcase_Widget extends Pxltheme_Core_Widget_Base{
    protected $name = 'pxl_showcase';
    protected $title = 'BR Showcase';
    protected $icon = 'eicon-parallax';
    protected $categories = array( 'pxltheme-core' );
    protected $params = '{"sections":[{"name":"section_content","label":"Content","tab":"content","controls":[{"name":"style","label":"Style","type":"select","options":{"style-1":"Style 1","style-2":"Style 2"},"default":"style-1"},{"name":"image","label":"Image","type":"media"},{"name":"title","label":"Title","type":"text"},{"name":"sub_title","label":"Sub Title","type":"text"},{"name":"title_typography","label":"Title Typography","type":"typography","control_type":"group","selector":"{{WRAPPER}} .pxl-showcase .pxl-item--title"},{"name":"sub_title_typography","label":"Sub Title Typography","type":"typography","control_type":"group","selector":"{{WRAPPER}} .pxl-showcase .pxl-item--subtitle"},{"name":"btn_text","label":"Button Text 1","type":"text"},{"name":"btn_link","label":"Button Link","type":"url","label_block":true},{"name":"btn_text_2","label":"Button Text 2","type":"text"},{"name":"btn_link_2","label":"Button Link","type":"url","label_block":true},{"name":"active","label":"Active","type":"select","options":{"":"No","yes":"Yes"},"default":""},{"name":"active_label","label":"Active Label","type":"text","condition":{"active":"yes"}},{"name":"label_typography","label":"Label Typography","type":"typography","control_type":"group","selector":"{{WRAPPER}} .pxl-showcase .pxl-item--label"},{"name":"btn_gradient","label":"Background Type","type":"background","control_type":"group","types":["gradient"],"selector":"{{WRAPPER}} .pxl-showcase2 .pxl-item--readmore a"}]}]}';
    protected $styles = array(  );
    protected $scripts = array(  );
}
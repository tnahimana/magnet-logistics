<?php

class IconHiddenPanel_Widget extends Pxltheme_Core_Widget_Base{
    protected $name = 'icon_hidden_panel';
    protected $title = 'BR Hidden Panel';
    protected $icon = 'eicon-menu-bar';
    protected $categories = array( 'pxltheme-core' );
    protected $params = '{"sections":[{"name":"section_content","label":"Content","tab":"content","controls":[{"name":"style","label":"Style","type":"select","default":"default","options":{"default":"Default","style-2":"Style 2"}},{"name":"content_template","label":"Select Template","type":"select","options":{"0":"None","4980":"Hidden Sidebar 2"},"default":"df","description":"Add new tab template: \"<a href=\"http:\/\/localhost:10003\/wp-admin\/edit.php?post_type=pxl-template\" target=\"_blank\">Click Here<\/a>\""},{"name":"icon_color","label":"Icon Color","type":"color","selectors":{"{{WRAPPER}} .pxl-hidden-panel-button .pxl-icon-line,{{WRAPPER}} .pxl-hidden-panel-button .pxl-icon-line::before, {{WRAPPER}} .pxl-hidden-panel-button .pxl-icon-line::after":"background-color: {{VALUE}};","{{WRAPPER}} .pxl-hidden-panel-button":"border-color: {{VALUE}};"}},{"name":"icon_color_hv","label":"Icon Color Hover","type":"color","selectors":{"{{WRAPPER}} .pxl-hidden-panel-button:hover .pxl-icon-line,{{WRAPPER}} .pxl-hidden-panel-button:hover .pxl-icon-line::before, {{WRAPPER}} .pxl-hidden-panel-button:hover .pxl-icon-line::after":"background-color: {{VALUE}} !important;","{{WRAPPER}} .pxl-hidden-panel-button:hover":"border-color: {{VALUE}} !important;"}},{"name":"bg_color","label":"Background Color","type":"color","selectors":{"{{WRAPPER}} .pxl-hidden-panel-button":"background-color: {{VALUE}};"}},{"name":"bg_color_hv","label":"Background Color Hover","type":"color","selectors":{"{{WRAPPER}} .pxl-hidden-panel-button:hover":"background-color: {{VALUE}};"}}]}]}';
    protected $styles = array(  );
    protected $scripts = array(  );
}
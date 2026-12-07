<?php

class PxlPagination_Widget extends Pxltheme_Core_Widget_Base{
    protected $name = 'pxl_pagination';
    protected $title = 'BR Pagination';
    protected $icon = 'eicon-apps';
    protected $categories = array( 'pxltheme-core' );
    protected $params = '{"sections":[{"name":"section_content","label":"Content","tab":"content","controls":[{"name":"prev_text","label":"Previous Text","type":"text","label_block":true},{"name":"next_text","label":"Next Text","type":"text","label_block":true}]}]}';
    protected $styles = array(  );
    protected $scripts = array(  );
}
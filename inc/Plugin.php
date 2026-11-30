<?php

namespace Wolf\Gallery;

class Plugin
{
    public function run()
    {
        add_action('init', [$this, 'init']);
    }

    public function init()
    {

        ini_set('upload_max_size', '256M');
        ini_set('post_max_size', '256M');
        ini_set('max_execution_time', '300');

        $api = new Api();

        $api->setup();

        $admin = new Admin();
        $admin->setup();

        $blocks = new Blocks();
        $blocks->register();
    }
}

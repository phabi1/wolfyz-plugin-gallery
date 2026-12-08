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
        $api = new Api();

        $api->setup();

        $admin = new Admin();
        $admin->setup();

        $blocks = new Blocks();
        $blocks->register();
    }
}

<?php

namespace Wolf\Gallery;

use Wolf\Core\Di\ContainerAwareInterface;
use Wolf\Core\Di\ContainerAwareTrait;
use Wolf\Core\Plugin;
use Wolf\Core\Rest\Routes;

class Api implements ContainerAwareInterface
{
    use ContainerAwareTrait;

    public function setup()
    {
        add_action('rest_api_init', function () {
            $this->registerRoutes();
        });
    }

    protected function getContainer()
    {
        if ($this->container === null) {
            $this->setContainer(Plugin::getContainer());
        }
        return $this->container;
    }


    public function registerRoutes()
    {
        $albumController = $this->getContainer()->get('wolf-gallery.controller.album');
        $itemController = $this->getContainer()->get('wolf-gallery.controller.item');
        $blocks = $this->getContainer()->get('wolf-gallery.blocks');

        register_rest_route('wolf-gallery/v1', '/albums/(?P<album_id>\d+)/items/batch', [
            'methods' => 'GET',
            'callback' => [$blocks, 'loadItems'],
            'permission_callback' => '__return_true',
            'args' => [
                'offset' => [
                    'default' => 0,
                    'sanitize_callback' => 'absint',
                ],
                'show_title' => [
                    'default' => true,
                    'sanitize_callback' => 'rest_sanitize_boolean',
                ],
                'show_description' => [
                    'default' => true,
                    'sanitize_callback' => 'rest_sanitize_boolean',
                ],
            ],
        ]);

        register_rest_route('wolf-gallery/v1', '/albums/(?P<album_id>\d+)/items/import', [
            'methods' => 'POST',
            'callback' => [$itemController, 'importAction'],
            'permission_callback' => [$itemController, 'importPermissionsCheck'],
        ]);

        register_rest_route('wolf-gallery/v1', '/albums/(?P<album_id>\d+)/items/upload-url', [
            'methods' => 'POST',
            'callback' => [$itemController, 'uploadUrlAction'],
            'permission_callback' => [$itemController, 'importPermissionsCheck'],
        ]);

        register_rest_route('wolf-gallery/v1', '/albums/(?P<album_id>\d+)/items/upload', [
            [
                'methods' => 'DELETE',
                'callback' => [$itemController, 'deleteUploadedPhotoAction'],
                'permission_callback' => [$itemController, 'importPermissionsCheck'],
            ],
        ]);

        /**
         * @var \Wolf\Core\Rest\Routes $routes
         */
        $routesHelper = $this->getContainer()->get('wolf.rest.routes');

        // No bulk routes: the admin does not use them.
        $actions = ['actions' => Routes::ROUTE_ITEMS | Routes::ROUTE_ITEM | Routes::ROUTE_CREATE | Routes::ROUTE_UPDATE | Routes::ROUTE_DELETE];
        $routesHelper->createRoutes('wolf-gallery/v1', 'albums', $albumController, $actions);
        $routesHelper->createRoutes('wolf-gallery/v1', 'albums/(?P<album_id>\d+)/items', $itemController, $actions);
    }
}

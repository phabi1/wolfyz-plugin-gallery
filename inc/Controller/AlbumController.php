<?php

namespace Wolf\Gallery\Controller;

use Wolf\Core\Mvc\Controller\EntityController;

class AlbumController extends EntityController
{
    protected $entityName = 'wolf-gallery.album';

    /** Albums are public; only administrators change them. */
    public function permissionsCheck($request)
    {
        return $request->get_method() === 'GET' || current_user_can('manage_options');
    }

    /** Deletes the album with its items and their media. */
    public function deleteAction($request)
    {
        $result = $this->getService('wolf.use-case.bus')->execute('wolf-gallery.delete-items', [
            'album_id' => (int) $this->getIdentifierValue($request),
        ]);

        return is_wp_error($result) ? $result : ['success' => true] + $result;
    }
}

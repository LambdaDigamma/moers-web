<?php

namespace Modules\News\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\News\Http\Requests\StorePostContentImageRequest;
use Modules\News\Models\Post;

/**
 * Stores a picture for the image and gallery nodes of the post editor. The editor keeps the
 * returned id in the node; the apps receive the picture through BuildPostBlocks.
 */
class PostContentImageController extends Controller
{
    public function store(StorePostContentImageRequest $request, Post $anypost): JsonResponse
    {
        $media = $anypost
            ->addMedia($request->file('image'))
            ->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);

        return new JsonResponse([
            'id' => $media->id,
            'url' => $media->getFullUrl(),
        ], 201);
    }
}

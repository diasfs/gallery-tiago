<?php

namespace App\Enum;

enum AlbumPhotoSort: string
{
    /** Manual upload order (`sortOrder`, then oldest `createdAt`). */
    case Upload = 'upload';

    /** Newest first (`createdAt` desc, then `sortOrder` desc). */
    case Recent = 'recent';
}
<?php

declare(strict_types=1);

namespace PoP\FileStore\Store;

use PoP\FileStore\File\AbstractFile;

use function json_encode;
use function is_null;
use function json_decode;

class JSONFileStore extends FileStore
{
    public function save(AbstractFile $file, mixed $contents): void
    {
        // Encode it and save it
        parent::save($file, (string)json_encode($contents));
    }

    public function get(AbstractFile $file): mixed
    {
        $contents = parent::get($file);
        if (!is_null($contents)) {
            // Decode it
            return json_decode($contents, true);
        }
        return array();
    }
}

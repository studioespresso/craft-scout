<?php

namespace rias\scout\serializer;

use League\Fractal\Serializer\ArraySerializer;

class AlgoliaSerializer extends ArraySerializer
{
    /**
     * Serialize a collection.
     */
    public function collection(?string $resourceKey, array $data): array
    {
        if ($resourceKey) {
            return [$resourceKey => $data];
        }

        return $data;
    }
}

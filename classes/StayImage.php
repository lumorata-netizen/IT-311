<?php

class StayImage
{
    private static function roomImages()
    {
        return [
            'standard room' => 'Standard Garden View.jpg',
            'standard garden view' => 'Standard Garden View.jpg',
            'cluster standard pool view' => 'CLUSTER STANDARD POOL VIEW.jpg',
            'deluxe garden view' => 'Deluxe Garden View.jpg',
            'deluxe pool view' => 'CLUSTER DELUXE POOL VIEW.jpg',
            'cluster deluxe pool view' => 'CLUSTER DELUXE POOL VIEW.jpg',
            'premier garden villa' => 'PREMIER GARDEN VILLA.jpg',
            'premier pool view' => 'PREMIER POOLVIEW.jpg',
            'premier poolview' => 'PREMIER POOLVIEW.jpg'
        ];
    }

    public static function forProperty($propertyName, $storedImage = '')
    {
        $propertyRooms = [
            'Standard Garden View' => 'Standard Garden View',
            'Standard Garden' => 'Standard Garden View',
            'Cluster Standard Pool View' => 'Cluster Standard Pool View',
            'Deluxe Garden View' => 'Deluxe Garden View',
            'Deluxe Garden' => 'Deluxe Garden View',
            'Cluster Deluxe Pool' => 'Cluster Deluxe Pool View',
            'Cluster Deluxe' => 'Cluster Deluxe Pool View',
            'premier garden villa' => 'Premier Garden Villa',
            'premier pool view' => 'Premier Pool View'
        ];

        $name = strtolower(trim((string) $propertyName));
        if (isset($propertyRooms[$name])) {
            return self::forRoom($propertyRooms[$name], $storedImage);
        }

        if (
            is_string($storedImage)
            && strpos($storedImage, 'assets/uploads/') === 0
            && strpos($storedImage, '..') === false
            && is_file(__DIR__ . '/../' . $storedImage)
        ) {
            return $storedImage;
        }

        return '';
    }

    public static function forRoom($roomName, $storedImage = '')
    {
        $roomImages = self::roomImages();
        $normalizedRoomName = strtolower(trim((string) $roomName));
        if (isset($roomImages[$normalizedRoomName])) {
            $imagePath = 'img/' . $roomImages[$normalizedRoomName];
            if (is_file(__DIR__ . '/../' . $imagePath)) {
                return $imagePath;
            }
        }

        if (
            is_string($storedImage)
            && strpos($storedImage, 'assets/uploads/') === 0
            && strpos($storedImage, '..') === false
            && is_file(__DIR__ . '/../' . $storedImage)
        ) {
            return $storedImage;
        }

        $fallbackImage = 'img/Standard Garden View.jpg';
        return is_file(__DIR__ . '/../' . $fallbackImage) ? $fallbackImage : '';
    }

    public static function label($imagePath)
    {
        $label = strtolower(pathinfo(basename((string) $imagePath), PATHINFO_FILENAME));
        $label = str_replace('poolview', 'pool view', $label);
        return ucwords($label);
    }

    public static function gallery()
    {
        $images = [];
        foreach (array_unique(array_values(self::roomImages())) as $filename) {
            $path = 'img/' . $filename;
            if (is_file(__DIR__ . '/../' . $path)) {
                $images[] = [
                    'path' => $path,
                    'label' => self::label($path)
                ];
            }
        }
        return $images;
    }
}

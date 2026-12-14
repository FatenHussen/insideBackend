<?php

return [
    /**
     * FR-LST-10 duplicate detection. The SRS names the signals (images,
     * neighborhood/type, area and price within a margin, description) but not
     * their values; these are engineering defaults pending business review.
     */
    'duplicates' => [
        'margin' => 0.10,
        'threshold' => 0.60,
    ],
];

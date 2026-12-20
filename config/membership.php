<?php

return [
    // Approved monthly prices only. Longer Premium prices are documented but no checkout is enabled.
    'plans' => [
        'free' => ['monthly_pkr' => 0, 'features' => ['profile', 'search', 'interests']],
        'basic' => ['monthly_pkr' => 1500, 'features' => ['profile', 'search', 'recommendations', 'interests', 'saved_profiles', 'visitor_count', 'visitor_identity']],
        'standard' => ['monthly_pkr' => 3000, 'features' => ['profile', 'search', 'recommendations', 'interests', 'saved_profiles', 'visitor_count', 'visitor_identity', 'incoming_likes', 'advanced_filters']],
        'premium' => ['monthly_pkr' => 4000, 'features' => ['profile', 'search', 'recommendations', 'interests', 'saved_profiles', 'visitor_count', 'visitor_identity', 'incoming_likes', 'advanced_filters', 'boost', 'priority_recommendations', 'anonymous_browsing']],
    ],
    'premium_duration_pkr' => [1 => 4000, 3 => 11000, 6 => 20000, 12 => 35000],
];

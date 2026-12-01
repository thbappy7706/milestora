<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Keyword dictionary
    |--------------------------------------------------------------------------
    |
    | Bilingual keywords used by the Markdown importer to classify headings
    | and lists. Extend these lists to teach the parser your own vocabulary.
    |
    */

    'keywords' => [
        'phase' => ['phase', 'stage', 'module', 'ফেজ', 'পর্ব', 'ধাপ'],
        'project' => ['project', 'capstone', 'প্রজেক্ট', 'ক্যাপস্টোন', 'প্রকল্প'],
        'checkpoint' => ['checkpoint', 'quiz', 'self-check', 'চেকপয়েন্ট', 'কুইজ'],
        'week' => ['week', 'সপ্তাহ'],
        'resource' => ['resource', 'resources', 'link', 'links', 'course', 'courses', 'book', 'books', 'রিসোর্স', 'লিংক', 'কোর্স', 'বই'],
        'learn' => ['learn', 'topics', 'শিখবেন', 'বিষয়'],
        'note' => ['routine', 'tracker', 'rules', 'tips', 'রুটিন', 'ট্র্যাকার', 'নিয়ম'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduling assumptions
    |--------------------------------------------------------------------------
    |
    | Used to convert "3 weeks" style durations into estimate minutes when the
    | file does not state a daily goal.
    |
    */

    'default_daily_goal_minutes' => 120,
    'default_active_days' => 6,

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    */

    'max_size_kb' => 10240,
    'max_nodes' => 5000,

];

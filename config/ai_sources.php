<?php

/*
 * Where the AI Assistant collects its knowledge from. Only RSS feeds and JSON endpoints that the site offers for this
 * purpose are listed here. Check each site's terms of use first. The collector fetches only these hosts.
 *
 * Types:
 *   rss  - an RSS 2.0 or Atom feed
 *   json - a JSON endpoint; `items` is the path to the list, and `title`, `link`, `summary` name the fields
 */
return [
    'user_agent' => env('AI_SOURCES_USER_AGENT', 'TaskManagerAssistant/1.0 (contact: admin@example.com)'),

    // Extra hosts whose links may be stored, when a feed links to another domain
    'allowed_hosts' => [],

    'sources' => [
        // 'example-news' => ['enabled' => true, 'type' => 'rss', 'url' => 'https://www.example.com/feed.xml', 'limit' => 20],
        // 'example-api' => [
        //     'enabled' => true, 'type' => 'json', 'url' => 'https://api.example.com/articles', 'limit' => 20,
        //     'items' => 'data', 'title' => 'title', 'link' => 'url', 'summary' => 'summary',
        // ],
    ],

    // Collected items not refreshed for this many days are removed
    'keep_days' => 30,
];

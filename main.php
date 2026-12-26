<?php

require_once __DIR__ . '/vendor/autoload.php';

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

// =============================================
// Configuration
// =============================================
define('YOUTUBE_API_KEY', $_ENV['API_KEY']);

define('IS_TABLET', filter_var($_ENV['IS_TABLET'] ?? false, FILTER_VALIDATE_BOOLEAN));

define('CACHE_DIR', __DIR__ . '/cache/'); // cache
define('CACHE_TTL', 900);

// =============================================
// Helpers
// =============================================

function youtube_api($endpoint, $params) {
    $params['key'] = YOUTUBE_API_KEY;
    $url = 'https://www.googleapis.com/youtube/v3/' . $endpoint . '?' . http_build_query($params);
    $response = file_get_contents($url);
    if ($response === false) return ['error' => 'API request failed'];
    return json_decode($response, true);
}

function cache_get($key) {
    $file = CACHE_DIR . md5($key) . '.json';
    if (file_exists($file) && (time() - filemtime($file) < CACHE_TTL)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

function cache_set($key, $data) {
    if (!is_dir(CACHE_DIR)) {
        mkdir(CACHE_DIR, 0755, true);
    }

    $file = CACHE_DIR . md5($key) . '.json';
    file_put_contents($file, json_encode($data));
}

function iso8601_to_seconds($iso) {
    preg_match('/PT(\d+H)?(\d+M)?(\d+S)?/', $iso, $matches);
    $h = (int) str_replace('H', '', $matches[1] ?? 0);
    $m = (int) str_replace('M', '', $matches[2] ?? 0);
    $s = (int) str_replace('S', '', $matches[3] ?? 0);
    return $h * 3600 + $m * 60 + $s;
}

function format_duration($seconds) {
    if ($seconds <= 0) return 'LIVE';
    $h = floor($seconds / 3600);
    $m = floor(($seconds % 3600) / 60);
    $s = $seconds % 60;
    return $h ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
}

function fmt($text) {
    return ['item_type' => 'formatted_string', 'runs' => [['text' => (string)$text]]];
}

function random_ctp() {
    return 'IhMIzezrzOjgxQIVw7R+Ch38bgAL';
}

function get_dislike_count($videoId) {
    $url = 'https://returnyoutubedislikeapi.com/votes?videoId=' . urlencode($videoId);

    $context = stream_context_create([
        'http' => [
            'timeout' => 2,
            'header' => "User-Agent: Mozilla/5.0 (compatible; PHP)\r\n"
        ]
    ]);
    $response = @file_get_contents($url, false, $context);
    
    if ($response === false) {
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 2);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; PHP)');
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode !== 200 || $response === false) {
                return 0;
            }
        } else {
            return 0;
        }
    }
    
    $data = json_decode($response, true);
    if (isset($data['dislikes']) && is_numeric($data['dislikes'])) {
        return (int)$data['dislikes'];
    }
    
    return 0;
}

// =============================================
// Objects builders
// =============================================

function build_compact_video($videoId, $title, $channelTitle, $thumbUrl, $durationSec, $viewCount, $isLive = false, $isWatched = false) {
    $durationStr = $isLive ? 'LIVE' : format_duration($durationSec);
    $viewCountStr = $viewCount ? number_format($viewCount) . ' views' : '';
    $badges = [];
    if ($isLive) {
        $badges[] = ['item_type' => 'badge', 'text' => fmt('LIVE')];
    }
    $endpoint = [
        'click_tracking_params' => random_ctp(),
        '_navigation_endpoint_type' => 'generic_url',
        'url' => '/watch?v=' . $videoId
    ];
    $thumbObj = [
        'url' => $thumbUrl,
        'width' => 120,
        'height' => 90,
        'thumb_width' => 120,
        'thumb_height' => 90,
        'posy' => 0,
        'posx' => 0,
        'stitched' => 1
    ];
    return [
        'item_type' => 'compact_video',
        'encrypted_id' => $videoId,
        'video_id' => $videoId,
        'title' => fmt($title),
        'short_byline' => fmt($channelTitle),
        'short_byline_text' => fmt($channelTitle),
        'view_count' => fmt($viewCountStr),
        'length' => [
            'item_type' => 'formatted_string',
            'accessibility' => ['label' => $durationStr],
            'runs' => [['text' => $durationStr]]
        ],
        'length_text' => fmt($durationStr),
        'length_seconds' => $durationSec,
        'thumbnail_info' => $thumbObj,
        'thumbnail' => $thumbObj,
        'endpoint' => $endpoint,
        'navigation_endpoint' => $endpoint,
        'is_watched' => $isWatched,
        'badges' => $badges,
        'menu' => [
            'items' => [[
                'item_type' => 'menu_service_item',
                'service_endpoint' => [
                    'click_tracking_params' => random_ctp(),
                    '_service_endpoint_type' => 'playlist_edit',
                    'params' => [
                        'playlist_id' => 'WL',
                        'video_id' => $videoId,
                        'session_token' => 'QUFFLUhqblY1SFFiWEdCMlFTeEJCWm4xLXlFOUV6NnVyZ3xBQ3Jtc0trRGVUSEwwUHBlX0swR21IUHhjcjljaGI0ajVtODVpLW02dHN2SGdlLWVaaHJ6SDg4ZDhsNzdtU0NqX3JZOXYzUDd2ZWNGMk83UGIwRWE1eW9vcERFYnpXV3VfUk13SzhJOXAwWE53dENuSmZrcXhSZw=='
                    ],
                    'url' => '/playlist_edit_service?action_add_video=1',
                    'actions' => [['action' => 1]]
                ],
                'text' => fmt('Add to Watch Later')
            ]]
        ],
        'upcoming_event_data' => ['start_time' => 0]
    ];
}

function build_compact_channel($channelId, $title, $thumbUrl, $subscriberCount, $videoCount) {
    $endpoint = [
        'click_tracking_params' => random_ctp(),
        '_navigation_endpoint_type' => 'generic_url',
        'url' => '/channel/' . $channelId
    ];
    $thumbObj = [
        'url' => $thumbUrl,
        'width' => 88,
        'height' => 88,
        'thumb_width' => 88,
        'thumb_height' => 88,
        'posy' => 0,
        'posx' => 0,
        'stitched' => 0
    ];
    return [
        'item_type' => 'compact_channel',
        'channel_id' => $channelId,
        'title' => fmt($title),
        'thumbnail' => $thumbObj,
        'thumbnail_info' => $thumbObj,
        'endpoint' => $endpoint,
        'navigation_endpoint' => $endpoint,
        'subscriber_count' => fmt(number_format($subscriberCount) . ' subscribers'),
        'video_count' => fmt(number_format($videoCount) . ' videos'),
    ];
}

function build_compact_playlist($playlistId, $title, $channelTitle, $thumbUrl, $videoCount) {
    $endpoint = [
        'click_tracking_params' => random_ctp(),
        '_navigation_endpoint_type' => 'generic_url',
        'url' => '/playlist?list=' . $playlistId
    ];
    $thumbObj = [
        'url' => $thumbUrl,
        'width' => 320,
        'height' => 180,
        'thumb_width' => 320,
        'thumb_height' => 180,
        'posy' => 0,
        'posx' => 0,
        'stitched' => 0
    ];
    $thumbInfoObj = [
        'url' => $thumbUrl,
        'width' => 120,
        'height' => 90,
        'thumb_width' => 120,
        'thumb_height' => 90,
        'posy' => 0,
        'posx' => 0,
        'stitched' => 1
    ];
    return [
        'item_type' => 'compact_playlist',
        'playlist_id' => $playlistId,
        'title' => fmt($title),
        'owner' => fmt($channelTitle),
        'short_byline' => fmt($channelTitle),
        'short_byline_text' => fmt($channelTitle),
        'video_count_short' => fmt((string)$videoCount),
        'video_count_short_text' => fmt((string)$videoCount),
        'thumbnail' => $thumbObj,
        'thumbnail_info' => $thumbInfoObj,
        'endpoint' => $endpoint,
        'navigation_endpoint' => $endpoint
    ];
}

function build_shelf($title, $items, $subtitle = '', $endpointUrl = '', $thumbnail = '') {
    $shelf = [
        'item_type' => 'shelf',
        'endpoint' => [
            'click_tracking_params' => random_ctp(),
            '_navigation_endpoint_type' => 'generic_url',
            'url' => $endpointUrl
        ],
        'title' => fmt($title),
        'thumbnail' => ['url' => ''],
        'content' => [
            'item_type' => 'vertical_list',
            'collapsed_state_button_text' => fmt('More'),
            'expanded_state_button_text' => fmt('Show all'),
            'collapsed_item_count' => 3,
            'items' => $items
        ],
        'subtitle' => fmt($subtitle)
    ];
    
    if ($thumbnail !== '') {
        $shelf['thumbnail'] = [
            'thumb_width' => 88,
            'url' => $thumbnail,
            'thumb_height' => 88,
            'stitched' => 0,
            'posy' => 19,
            'posx' => 0
        ];
    }
    
    return $shelf;
}

function build_item_section($contents) {
    return ['item_type' => 'item_section', 'contents' => $contents, 'continuations' => []];
}

function build_section_list($contents, $continuations = []) {
    return ['item_type' => 'section_list', 'contents' => $contents, 'continuations' => $continuations];
}

function build_tab($title, $selected, $content, $url = '/') {
    return [
        'item_type' => 'tab',
        'endpoint' => [
            'click_tracking_params' => random_ctp(),
            '_navigation_endpoint_type' => 'generic_url',
            'url' => $url
        ],
        'selected' => $selected,
        'title' => $title,
        'content' => $content
    ];
}

function build_playlist_video($videoId, $title, $channelTitle, $thumbUrl, $durationSec, $viewCount, $isLive = false, $playlistId = '') {
    $durationStr = $isLive ? 'LIVE' : format_duration($durationSec);

    $navEndpoint = [
        'click_tracking_params' => random_ctp(),
        '_navigation_endpoint_type' => 'generic_url',
        'url' => '/watch?list=' . $playlistId . '&v=' . $videoId
    ];

    return [
        'item_type' => 'playlist_video',
        'video_id' => $videoId,
        'title' => fmt($title),
        'short_byline' => fmt($channelTitle),
        'short_byline_text' => fmt($channelTitle),
        'length' => [
            'item_type' => 'formatted_string',
            'accessibility' => ['label' => $durationStr],
            'runs' => [['text' => $durationStr]]
        ],
        'length_text' => fmt($durationStr),
        'thumbnail' => [
            'url' => $thumbUrl,
            'width' => 320,
            'height' => 180,
            'thumb_width' => 320,
            'thumb_height' => 180,
            'posy' => 0,
            'posx' => 0,
            'stitched' => 0
        ],
        'thumbnail_info' => [
            'url' => $thumbUrl,
            'width' => 120,
            'height' => 90,
            'thumb_width' => 120,
            'thumb_height' => 90,
            'posy' => 0,
            'posx' => 0,
            'stitched' => 1
        ],
        'endpoint' => $navEndpoint,
        'navigation_endpoint' => $navEndpoint,
        'is_watched' => false,
        'set_video_id' => $videoId,
        'annotation' => '',
        'bottom_standalone_badge' => null,
        'menu' => [
            'items' => [[
                'item_type' => 'menu_service_item',
                'service_endpoint' => [
                    'click_tracking_params' => random_ctp(),
                    '_service_endpoint_type' => 'playlist_edit',
                    'params' => [
                        'playlist_id' => 'WL',
                        'video_id' => $videoId,
                        'session_token' => 'QUFFLUhqbVg5ZHZkSmpIZjY0bVJPYThZZzVBZTRjNzVGQXxBQ3Jtc0tsNnRjVXZKQVlJcjdFWDQyanljZTlQeXFzVVlPcVRKOXVfUFBEeUozZGdwdV9VZzhRUXFwUnJCUUJrb1J4XzF5WDFvSGNaSUx4NmdTWUtlQUlVMThpWUlkalpRd2RPTTdSRGZxY3IyekowNFg0ZkpNREQ2cDdCQzdsM1lsVU5qbm1PNWFtWl9ONHhhSjhGemM4QUhlWWJXWEd6cXc='
                    ],
                    'url' => '/playlist_edit_service?action_add_video=1',
                    'actions' => [['action' => 1]]
                ],
                'text' => fmt('Add to Watch Later')
            ]]
        ]
    ];
}

// =============================================
// Controllers
// =============================================

/** /feed */
function handle_feed($params) {
    $cacheKey = 'feed_' . ($params['ctoken'] ?? '');
    if ($cached = cache_get($cacheKey)) return $cached;

    $sections = [];

    // Popular Right Now
    $popular = youtube_api('videos', [
        'part' => 'snippet,contentDetails,statistics',
        'chart' => 'mostPopular',
        'maxResults' => 10,
        'regionCode' => 'US'
    ]);

    $videos = [];
    if (!isset($popular['error']) && !empty($popular['items'])) {
        foreach ($popular['items'] as $item) {
            $videos[] = build_compact_video(
                $item['id'],
                $item['snippet']['title'],
                $item['snippet']['channelTitle'],
                $item['snippet']['thumbnails']['default']['url'] ?? '',
                iso8601_to_seconds($item['contentDetails']['duration']),
                $item['statistics']['viewCount'] ?? 0,
                ($item['snippet']['liveBroadcastContent'] ?? 'none') === 'live'
            );
        }
    }

    if (!empty($videos)) {
        $shelf = build_shelf('Popular Right Now', $videos, '', '', 'https://web.archive.org/web/20160108040218im_/https://yt3.ggpht.com/1iSJqBRmL9FGwCqisL_l8xWGV82F5z4j9oqbcGD1qQmmWXTlNtsiWBlSuIaBx7w4pzAtvLZhzMBjf4m0ew=s88-nd');
        $sections[] = [
            'item_type' => 'item_section',
            'contents' => [$shelf],
            'continuations' => []
        ];
    }

    $sectionList = [
        'item_type' => 'section_list',
        'contents' => $sections,
        'continuations' => []
    ];

    $response = [
        'result' => 'ok',
        'conn' => 'wifi',
        'build_id' => 0,
        'content' => [
            'header' => ['title' => fmt('Home')],
            'feed_name' => 'what_to_watch',
            'single_column_browse_results' => [
                'tabs' => [build_tab('Home', true, $sectionList, '/')]
            ],
            'survey' => null
        ]
    ];

    cache_set($cacheKey, $response);
    return $response;
}

/** /results */
function handle_results($params) {
    $query = $params['q'] ?? '';
    $searchType = $params['search_type'] ?? 'by_search';
    $isContinuation = !empty($params['action_continuation']) || !empty($params['ctoken']);

    $pageToken = null;
    if (!empty($params['ctoken'])) {
        $decoded = base64_decode($params['ctoken']);
        $tokenData = json_decode($decoded, true);
        if (is_array($tokenData) && isset($tokenData['pageToken'])) {
            $pageToken = $tokenData['pageToken'];
            if ($query === '' && !empty($tokenData['q'])) {
                $query = $tokenData['q'];
            }
            if (!isset($params['search_type']) && !empty($tokenData['search_type'])) {
                $searchType = $tokenData['search_type'];
            }
        } else {
            $pageToken = $decoded;
        }
    }

    $cacheKey = 'results' . md5($query . $searchType . $pageToken . ($isContinuation ? 'c' : ''));
    if ($cached = cache_get($cacheKey)) return $cached;

    $items = [];
    $nextPageToken = null;

    if ($searchType == 'by_search') {
        $searchParams = [
            'part' => 'snippet',
            'type' => 'video,channel,playlist',
            'q' => $query,
            'maxResults' => 20,
            'regionCode' => 'US'
        ];
        if ($pageToken) $searchParams['pageToken'] = $pageToken;

        $data = youtube_api('search', $searchParams);
        if (isset($data['error'])) return ['result' => 'error', 'message' => 'API error'];

        $itemsData = $data['items'] ?? [];
        $nextPageToken = $data['nextPageToken'] ?? null;

        $videoIds = [];
        $channelIds = [];
        $playlistIds = [];
        foreach ($itemsData as $item) {
            if (!empty($item['id']['videoId'])) {
                $videoIds[] = $item['id']['videoId'];
            } elseif (!empty($item['id']['channelId'])) {
                $channelIds[] = $item['id']['channelId'];
            } elseif (!empty($item['id']['playlistId'])) {
                $playlistIds[] = $item['id']['playlistId'];
            }
        }

        $videoDetails = [];
        if (!empty($videoIds)) {
            $details = youtube_api('videos', [
                'part' => 'contentDetails,statistics,snippet',
                'id' => implode(',', $videoIds)
            ]);
            foreach ($details['items'] ?? [] as $v) {
                $videoDetails[$v['id']] = [
                    'duration' => iso8601_to_seconds($v['contentDetails']['duration']),
                    'viewCount' => $v['statistics']['viewCount'] ?? 0,
                    'isLive' => ($v['snippet']['liveBroadcastContent'] ?? 'none') === 'live'
                ];
            }
        }

        $channelStats = [];
        if (!empty($channelIds)) {
            $stats = youtube_api('channels', [
                'part' => 'statistics',
                'id' => implode(',', $channelIds)
            ]);
            foreach ($stats['items'] ?? [] as $ch) {
                $channelStats[$ch['id']] = [
                    'subscriberCount' => $ch['statistics']['subscriberCount'] ?? 0,
                    'videoCount' => $ch['statistics']['videoCount'] ?? 0
                ];
            }
        }

        $playlistCounts = [];
        if (!empty($playlistIds)) {
            $pls = youtube_api('playlists', [
                'part' => 'contentDetails',
                'id' => implode(',', $playlistIds)
            ]);
            foreach ($pls['items'] ?? [] as $pl) {
                $playlistCounts[$pl['id']] = $pl['contentDetails']['itemCount'] ?? 0;
            }
        }

        foreach ($itemsData as $item) {
            if (!empty($item['id']['videoId'])) {
                $vid = $item['id']['videoId'];
                $d = $videoDetails[$vid] ?? ['duration' => 0, 'viewCount' => 0, 'isLive' => false];
                $items[] = build_compact_video(
                    $vid,
                    $item['snippet']['title'],
                    $item['snippet']['channelTitle'],
                    $item['snippet']['thumbnails']['default']['url'] ?? '',
                    $d['duration'],
                    $d['viewCount'],
                    $d['isLive']
                );
            } elseif (!empty($item['id']['channelId'])) {
                $cid = $item['id']['channelId'];
                $s = $channelStats[$cid] ?? ['subscriberCount' => 0, 'videoCount' => 0];
                $items[] = build_compact_channel(
                    $cid,
                    $item['snippet']['title'],
                    $item['snippet']['thumbnails']['default']['url'] ?? '',
                    $s['subscriberCount'],
                    $s['videoCount']
                );
            } elseif (!empty($item['id']['playlistId'])) {
                $pid = $item['id']['playlistId'];
                $items[] = build_compact_playlist(
                    $pid,
                    $item['snippet']['title'],
                    $item['snippet']['channelTitle'],
                    $item['snippet']['thumbnails']['default']['url'] ?? '',
                    $playlistCounts[$pid] ?? 0
                );
            }
        }
    } elseif ($searchType == 'search_users') {
        $searchParams = [
            'part' => 'snippet',
            'type' => 'channel',
            'q' => $query,
            'maxResults' => 20,
            'regionCode' => 'US'
        ];
        if ($pageToken) $searchParams['pageToken'] = $pageToken;
        $data = youtube_api('search', $searchParams);
        if (isset($data['error'])) return ['result' => 'error', 'message' => 'API error'];
        $itemsData = $data['items'] ?? [];
        $nextPageToken = $data['nextPageToken'] ?? null;
        $channelIds = array_map(function($i) { return $i['id']['channelId']; }, $itemsData);
        $channelStats = [];
        if (!empty($channelIds)) {
            $stats = youtube_api('channels', ['part' => 'statistics', 'id' => implode(',', $channelIds)]);
            foreach ($stats['items'] ?? [] as $ch) {
                $channelStats[$ch['id']] = [
                    'subscriberCount' => $ch['statistics']['subscriberCount'] ?? 0,
                    'videoCount' => $ch['statistics']['videoCount'] ?? 0
                ];
            }
        }
        foreach ($itemsData as $item) {
            $cid = $item['id']['channelId'];
            $s = $channelStats[$cid] ?? ['subscriberCount' => 0, 'videoCount' => 0];
            $items[] = build_compact_channel(
                $cid,
                $item['snippet']['title'],
                $item['snippet']['thumbnails']['default']['url'] ?? '',
                $s['subscriberCount'],
                $s['videoCount']
            );
        }
    } elseif ($searchType == 'search_playlists') {
        $searchParams = [
            'part' => 'snippet',
            'type' => 'playlist',
            'q' => $query,
            'maxResults' => 20,
            'regionCode' => 'US'
        ];
        if ($pageToken) $searchParams['pageToken'] = $pageToken;
        $data = youtube_api('search', $searchParams);
        if (isset($data['error'])) return ['result' => 'error', 'message' => 'API error'];
        $itemsData = $data['items'] ?? [];
        $nextPageToken = $data['nextPageToken'] ?? null;
        foreach ($itemsData as $item) {
            $items[] = build_compact_playlist(
                $item['id']['playlistId'],
                $item['snippet']['title'],
                $item['snippet']['channelTitle'],
                $item['snippet']['thumbnails']['default']['url'] ?? '',
                $item['snippet']['videoCount'] ?? 0
            );
        }
    }

    $continuations = [];
    if ($nextPageToken) {
        $tokenPayload = [
            'pageToken' => $nextPageToken,
            'q' => $query,
            'search_type' => $searchType
        ];
        $continuations[] = [
            'item_type' => 'next_continuation_data',
            'click_tracking_params' => random_ctp(),
            'continuation' => base64_encode(json_encode($tokenPayload))
        ];
    }

    if ($isContinuation) {
        $section = [
            'item_type' => 'item_section',
            'contents' => $items,
            'continuations' => $continuations
        ];
        $response = [
            'result' => 'ok',
            'conn' => 'wifi',
            'signed_in_username' => '',
            'build_id' => 0,
            'content' => [
                'continuation_contents' => $section
            ]
        ];
    } else {
        $response = [
            'result' => 'ok',
            'conn' => 'wifi',
            'build_id' => 0,
            'content' => [
                'search_results' => [
                    'contents' => $items,
                    'continuations' => $continuations
                ],
                'pyv' => ['request_afc' => false]
            ]
        ];
    }

    cache_set($cacheKey, $response);
    return $response;
}

// =============================================
// Channel controller
// =============================================
function handle_browse($params) {
    $browseId = $params['browse_id'] ?? '';
    if (!$browseId) {
        return ['result' => 'error', 'message' => 'Missing browse_id'];
    }

    if (isset($params['ctoken'])) {
        $pageToken = base64_decode($params['ctoken']);
        $searchParams = [
            'part' => 'snippet',
            'channelId' => $browseId,
            'type' => 'video',
            'order' => 'date',
            'maxResults' => 20,
            'pageToken' => $pageToken
        ];
        $searchData = youtube_api('search', $searchParams);
        $videoItems = $searchData['items'] ?? [];
        $nextPageToken = $searchData['nextPageToken'] ?? null;

        $videoIds = array_filter(array_map(function($i) { return $i['id']['videoId'] ?? null; }, $videoItems));
        $videoDetails = [];
        if (!empty($videoIds)) {
            $details = youtube_api('videos', ['part' => 'contentDetails,statistics', 'id' => implode(',', $videoIds)]);
            foreach ($details['items'] ?? [] as $v) {
                $videoDetails[$v['id']] = [
                    'duration' => iso8601_to_seconds($v['contentDetails']['duration']),
                    'viewCount' => $v['statistics']['viewCount'] ?? 0
                ];
            }
        }

        $videos = [];
        foreach ($videoItems as $item) {
            $vid = $item['id']['videoId'] ?? null;
            if (!$vid) continue;
            $d = $videoDetails[$vid] ?? ['duration' => 0, 'viewCount' => 0];
            $thumbnails = $item['snippet']['thumbnails'] ?? [];
            $thumbUrl = $thumbnails['default']['url'] ?? $thumbnails['medium']['url'] ?? '';
            $videos[] = build_compact_video(
                $vid,
                $item['snippet']['title'] ?? 'Untitled',
                $item['snippet']['channelTitle'] ?? 'Unknown',
                $thumbUrl,
                $d['duration'],
                $d['viewCount'],
                false
            );
        }

        $section = [
            'item_type' => 'item_section',
            'contents' => $videos,
            'continuations' => []
        ];
        if ($nextPageToken) {
            $section['continuations'][] = [
                'item_type' => 'next_continuation_data',
                'click_tracking_params' => random_ctp(),
                'continuation' => base64_encode($nextPageToken)
            ];
        }

        $response = [
            'result' => 'ok',
            'conn' => 'wifi',
            'build_signature' => 'en:0',
            'signed_in_username' => '',
            'build_id' => 0,
            'content' => [
                'continuation_contents' => $section
            ]
        ];
        header('Content-Type: application/json; charset=utf-8');
        echo ")]}'" . json_encode($response);
        exit;
    }

    $cacheKey = 'browse_' . $browseId . '_' . ($params['tab'] ?? 'home');
    if ($cached = cache_get($cacheKey)) return $cached;

    // Получение данных канала
    $channelData = youtube_api('channels', [
        'part' => 'snippet,statistics,brandingSettings',
        'id' => $browseId
    ]);
    if (empty($channelData['items'])) {
        return ['result' => 'error', 'message' => 'Channel not found'];
    }
    $channel = $channelData['items'][0];
    $snippet = $channel['snippet'];
    $statistics = $channel['statistics'];
    $branding = $channel['brandingSettings'] ?? [];

    $selectedTab = $params['tab'] ?? 'home';
    $subscriberCount = (int)($statistics['subscriberCount'] ?? 0);
    $viewCount = (int)($statistics['viewCount'] ?? 0);
    $videoCount = (int)($statistics['videoCount'] ?? 0);

    $searchParams = [
        'part' => 'snippet',
        'channelId' => $browseId,
        'type' => 'video',
        'order' => 'date',
        'maxResults' => 20
    ];
    $searchData = youtube_api('search', $searchParams);
    $videoItems = $searchData['items'] ?? [];
    $nextPageToken = $searchData['nextPageToken'] ?? null;

    $videoIds = array_filter(array_map(function($i) { return $i['id']['videoId'] ?? null; }, $videoItems));
    $videoDetails = [];
    if (!empty($videoIds)) {
        $details = youtube_api('videos', ['part' => 'contentDetails,statistics', 'id' => implode(',', $videoIds)]);
        foreach ($details['items'] ?? [] as $v) {
            $videoDetails[$v['id']] = [
                'duration' => iso8601_to_seconds($v['contentDetails']['duration']),
                'viewCount' => $v['statistics']['viewCount'] ?? 0
            ];
        }
    }

    // all videos
    $allVideos = [];
    foreach ($videoItems as $item) {
        $vid = $item['id']['videoId'] ?? null;
        if (!$vid) continue;
        $d = $videoDetails[$vid] ?? ['duration' => 0, 'viewCount' => 0];
        $thumbnails = $item['snippet']['thumbnails'] ?? [];
        $thumbUrl = $thumbnails['default']['url'] ?? $thumbnails['medium']['url'] ?? '';
        $allVideos[] = build_compact_video(
            $vid,
            $item['snippet']['title'] ?? 'Untitled',
            $item['snippet']['channelTitle'] ?? 'Unknown',
            $thumbUrl,
            $d['duration'],
            $d['viewCount'],
            false
        );
    }

    // channel playlists
    $playlistItems = [];
    $playlistsData = youtube_api('playlists', [
        'part' => 'snippet,contentDetails',
        'channelId' => $browseId,
        'maxResults' => 20
    ]);
    if (!empty($playlistsData['items'])) {
        foreach ($playlistsData['items'] as $pl) {
            $plVideoCount = $pl['contentDetails']['itemCount'] ?? 0;
            if ($plVideoCount == 0) {
                $itemsData = youtube_api('playlistItems', [
                    'part' => 'snippet',
                    'playlistId' => $pl['id'],
                    'maxResults' => 1
                ]);
                $plVideoCount = $itemsData['pageInfo']['totalResults'] ?? 0;
            }
            $playlistItems[] = build_compact_playlist(
                $pl['id'],
                $pl['snippet']['title'],
                $snippet['title'],
                $pl['snippet']['thumbnails']['default']['url'] ?? '',
                $plVideoCount
            );
        }
    }

    // shelves for home
    $homeVideos = array_slice($allVideos, 0, 10);
    $homePlaylists = array_slice($playlistItems, 0, 5);

    $shelfVideos = build_shelf('Videos', $homeVideos);
    $shelfPlaylists = build_shelf('Playlists', $homePlaylists);

    $homeSectionList = [
        'item_type' => 'section_list',
        'contents' => [
            ['item_type' => 'item_section', 'contents' => [$shelfVideos], 'continuations' => []],
            ['item_type' => 'item_section', 'contents' => [$shelfPlaylists], 'continuations' => []]
        ],
        'continuations' => []
    ];

    // videos
    $videoSection = [
        'item_type' => 'item_section',
        'contents' => $allVideos,
        'continuations' => []
    ];
    if ($nextPageToken) {
        $videoSection['continuations'][] = [
            'item_type' => 'next_continuation_data',
            'click_tracking_params' => random_ctp(),
            'continuation' => base64_encode($nextPageToken)
        ];
    }
    $videoContent = [
        'item_type' => 'section_list',
        'contents' => [$videoSection],
        'continuations' => []
    ];

    // playlists
    $playlistContent = null;
    if (!empty($playlistItems)) {
        $playlistSection = [
            'item_type' => 'item_section',
            'contents' => $playlistItems,
            'continuations' => []
        ];
        $playlistContent = [
            'item_type' => 'section_list',
            'contents' => [$playlistSection],
            'continuations' => []
        ];
    }

    // tabs
    $tabs = [];
    $tabs[] = [
        'item_type' => 'tab',
        'title' => 'Home',
        'selected' => ($selectedTab === 'home'),
        'content' => $homeSectionList,
        'endpoint' => [
            'click_tracking_params' => random_ctp(),
            '_navigation_endpoint_type' => 'generic_url',
            'url' => '/browse?browse_id=' . $browseId . '&tab=home'
        ]
    ];
    $tabs[] = [
        'item_type' => 'tab',
        'title' => 'Videos',
        'selected' => ($selectedTab === 'videos'),
        'content' => $videoContent,
        'endpoint' => [
            'click_tracking_params' => random_ctp(),
            '_navigation_endpoint_type' => 'generic_url',
            'url' => '/browse?browse_id=' . $browseId . '&tab=videos'
        ]
    ];
    if (!empty($playlistItems)) {
        $tabs[] = [
            'item_type' => 'tab',
            'title' => 'Playlists',
            'selected' => ($selectedTab === 'playlists'),
            'content' => $playlistContent,
            'endpoint' => [
                'click_tracking_params' => random_ctp(),
                '_navigation_endpoint_type' => 'generic_url',
                'url' => '/browse?browse_id=' . $browseId . '&tab=playlists'
            ]
        ];
    }

    // channel header
    $brandingImage = $branding['image'] ?? [];
    $bannerUrl = $brandingImage['bannerExternalUrl'] ?? '';
    $bannerMobile = $brandingImage['bannerMobileExtraHdImageUrl'] ?? 
                    $brandingImage['bannerMobileHdImageUrl'] ?? 
                    $brandingImage['bannerMobileMediumImageUrl'] ?? '';
    $bannerImage = $bannerMobile ?: $bannerUrl;
    
    $hasBanner = !empty($brandingImage['bannerExternalUrl']) || 
                    !empty($brandingImage['bannerMobileExtraHdImageUrl']) ||
                    !empty($brandingImage['bannerMobileHdImageUrl']) ||
                    !empty($brandingImage['bannerMobileMediumImageUrl']);

    $xsrfToken = 'QUFFLUhqa2NMbUdKTDZlZWl4aFBIVnQwN3FyTmc2M0hwQXxBQ3Jtc0trX044MG5iMHl6T0VLU1ljSUJ2dzB5a2ExX0Z2b1M3UjBmcVZpdXNoWVZEbjNQNjJYMUZEalJOOVIzR3RNdzZSQmxtWjBKWHhueDNzZXQ4QVNkcUZaRlg2Vno2TVhIaURwVWlyYmxEbHJYdllqOXRBRjBKc3NRV2lPUTZaZ0MtMjJDVkFXTnJaTllYZVZFNm1fUFNsWk5jbDlUbEE=';

    $header = [
        'item_type' => 'channel_header',
        'channel_id' => $browseId,
        'title' => $snippet['title'],
        'avatar' => [
            'url' => $snippet['thumbnails']['default']['url'] ?? '',
            'width' => 88,
            'height' => 88,
            'posy' => 0,
            'posx' => 0,
            'stitched' => 0,
            'thumb_width' => 88,
            'thumb_height' => 88
        ],
        'channel_url' => '/channel/' . $browseId,
        'subscriber_count' => $subscriberCount,
        'subscribe_button' => [
            'item_type' => 'subscribe_button',
            'subscribed' => false,
            'channel_id' => $browseId,
            'xsrf_token' => $xsrfToken,
            'subscriber_count_text' => fmt(number_format($subscriberCount)),
            'long_subscriber_count_text' => fmt(number_format($subscriberCount) . ' subscribers'),
            'unsubscribed_button_text' => fmt('Subscribe'),
            'subscribed_button_text' => fmt('Subscribed'),
            'service_endpoints' => [
                [
                    '_service_endpoint_type' => 'subscribe',
                    'url' => '/subscription_service?action_subscribe=1',
                    'click_tracking_params' => random_ctp(),
                    'params' => ['session_token' => $xsrfToken, 'channel_ids' => $browseId]
                ],
                [
                    '_service_endpoint_type' => 'unsubscribe',
                    'url' => '/subscription_service?action_unsubscribe=1',
                    'click_tracking_params' => random_ctp(),
                    'params' => ['session_token' => $xsrfToken, 'channel_ids' => $browseId]
                ]
            ],
            'type' => 'free',
            'style_type' => 'unknown',
            'enabled' => true
        ],
        'video_count_text' => fmt(number_format($videoCount) . ' videos'),
        'visibility' => 'PUBLIC',
        'analytics_id' => '',
        'description' => $snippet['description'] ?? ''
    ];
    
    if ($hasBanner && !empty($bannerImage)) {
       $header['banner_image'] = [
           'url' => $bannerImage,
           'width' => 1280,
           'height' => 270,
           'posy' => 0,
           'posx' => 0,
           'stitched' => 0,
           'thumb_width' => 1280,
           'thumb_height' => 270
        ];
        $header['banner_image_hd'] = [
            'url' => $bannerImage,
            'width' => 2560,
            'height' => 540,
            'posy' => 0,
            'posx' => 0,
            'stitched' => 0,
            'thumb_width' => 2560,
            'thumb_height' => 540
        ];
    }

    $metadata = [
        'tracking_image_url' => '',
        'channel_conversion_url' => '',
        'analytics_id' => ''
    ];

    $response = [
        'result' => 'ok',
        'conn' => 'wifi',
        'build_id' => 0,
        'content' => [
            'browse_id' => $browseId,
            'header' => $header,
            'metadata' => $metadata,
            'tab_settings' => ['available_tabs' => $tabs]
        ]
    ];

    cache_set($cacheKey, $response);
    return $response;
}

function handle_playlist($params) {
    $playlistId = $params['list'] ?? '';
    if (!$playlistId) {
        return ['result' => 'error', 'message' => 'Missing list'];
    }

    $cacheKey = 'playlist_' . $playlistId;
    if ($cached = cache_get($cacheKey)) return $cached;

    $plData = youtube_api('playlists', [
        'part' => 'snippet,contentDetails',
        'id' => $playlistId
    ]);
    if (empty($plData['items'])) {
        return ['result' => 'error', 'message' => 'Playlist not found'];
    }
    $playlist = $plData['items'][0];
    $plSnippet = $playlist['snippet'];
    $plContentDetails = $playlist['contentDetails'];

    $itemsData = youtube_api('playlistItems', [
        'part' => 'snippet',
        'playlistId' => $playlistId,
        'maxResults' => 50
    ]);
    $videoItems = $itemsData['items'] ?? [];
    $videoIds = array_map(function($i) { return $i['snippet']['resourceId']['videoId']; }, $videoItems);

    $videoDetails = [];
    if (!empty($videoIds)) {
        $details = youtube_api('videos', [
            'part' => 'contentDetails,statistics,snippet',
            'id' => implode(',', $videoIds)
        ]);
        foreach ($details['items'] ?? [] as $v) {
            $videoDetails[$v['id']] = [
                'duration' => iso8601_to_seconds($v['contentDetails']['duration']),
                'viewCount' => $v['statistics']['viewCount'] ?? 0,
                'isLive' => ($v['snippet']['liveBroadcastContent'] ?? 'none') === 'live'
            ];
        }
    }

    $videos = [];
    foreach ($videoItems as $item) {
        $vid = $item['snippet']['resourceId']['videoId'];
        $d = $videoDetails[$vid] ?? ['duration' => 0, 'viewCount' => 0, 'isLive' => false];
        $videos[] = build_playlist_video(
            $vid,
            $item['snippet']['title'],
            $item['snippet']['channelTitle'],
            $item['snippet']['thumbnails']['default']['url'] ?? '',
            $d['duration'],
            $d['viewCount'],
            $d['isLive'],
            $playlistId
        );
    }

    $totalVideos = count($videos);
    $playlistTitle = $plSnippet['title'] ?? 'Untitled playlist';
    $playlistDescription = $plSnippet['description'] ?? '';
    $channelId = $plSnippet['channelId'] ?? '';
    $channelTitle = $plSnippet['channelTitle'] ?? 'Unknown channel';
    $thumbnailUrl = $plSnippet['thumbnails']['default']['url'] ?? '';

    $totalSeconds = array_sum(array_column($videoDetails, 'duration'));
    $totalLength = $totalSeconds > 0 ? format_duration($totalSeconds) : 'N/A';

    $xsrfToken = 'QUFFLUhqa2w3NmFIMU9tSDBYN0h5c3hQcW84WjlzWTNoZ3xBQ3Jtc0tsUm1BcnlTMVR0OFY0dmNlbTljLUNnbnNFaGxueHdhRGpybWVLbUJDLWlLYW9JdGJ6LXRFdUZTWGVwVzN4ak03RWlvVm15dVdoVEhTZV91ckMyc2dQMUtSMzNITUR4d0lXNENFT3A5aEZaamdLWGZPam9RTXdHMkVEU3BNOGJxdzJyazZybzJiMi1mMmtNcGlYaG5DVlBnM0Y1cHc=';

    $playlistHeader = [
        'playlist_id' => $playlistId,
        'title' => fmt($playlistTitle),
        'thumbnail' => [
            'url' => $thumbnailUrl,
            'width' => 320,
            'height' => 180,
            'thumb_width' => 320,
            'thumb_height' => 180,
            'posy' => 0,
            'posx' => 0,
            'stitched' => 0
        ],
        'num_videos_text' => fmt($totalVideos . ' videos'),
        'owner_endpoint' => [
            'url' => '/channel/' . $channelId,
            'click_tracking_params' => random_ctp(),
            '_navigation_endpoint_type' => 'generic_url'
        ],
        'owner_text' => fmt($channelTitle),
        'total_length' => fmt($totalLength),
        'view_count_text' => fmt(''),
        'description' => fmt($playlistDescription),
        'play_endpoint' => [
            'url' => '/playlist?list=' . $playlistId . '&play=1',
            'click_tracking_params' => random_ctp(),
            '_navigation_endpoint_type' => 'generic_url'
        ],
        'share_data' => ['can_share' => true],
        'like_button' => [
            'item_type' => 'like_button',
            'like_count' => 0,
            'dislike_count' => 0,
            'like_count_with_like_text' => fmt('0'),
            'dislike_count_with_dislike_text' => fmt('0'),
            'like_count_text' => fmt('0'),
            'dislike_count_text' => fmt('0'),
            'xsrf_token' => $xsrfToken,
            'like_status' => 'indifferent',
            'target' => [
                'video_id' => '',
                'playlist_id' => $playlistId
            ]
        ],
        'is_editable' => false,
        'privacy' => $plSnippet['privacy'] ?? 'public',
        'owner_thumbnail' => ['url' => ''],
        'banner' => null
    ];

    $videoList = [
        'item_type' => 'playlist_video_list',
        'playlist_id' => $playlistId,
        'contents' => $videos,
        'continuations' => []
    ];
    $section = [
        'item_type' => 'item_section',
        'contents' => [$videoList],
        'continuations' => []
    ];
    $sectionList = [
        'item_type' => 'section_list',
        'contents' => [$section],
        'continuations' => []
    ];

    $response = [
        'result' => 'ok',
        'conn' => 'wifi',
        'build_id' => 0,
        'content' => [
            'playlist_header' => $playlistHeader,
            'section_list' => $sectionList
        ]
    ];

    cache_set($cacheKey, $response);
    return $response;
}

// =============================================
// Watch controller
// =============================================
function handle_watch($params) {
    $videoId = $params['v'] ?? '';
    if (!$videoId) {
        return ['result' => 'error', 'message' => 'Missing video id'];
    }
    
    $playlistId = $params['list'] ?? '';

    $cacheKey = 'watch_' . $videoId;
    if ($cached = cache_get($cacheKey)) return $cached;

    $videoData = youtube_api('videos', [
        'part' => 'snippet,statistics,contentDetails',
        'id' => $videoId
    ]);
    if (empty($videoData['items'])) {
        return ['result' => 'error', 'message' => 'Video not found'];
    }
    $video = $videoData['items'][0];
    $snippet = $video['snippet'];
    $statistics = $video['statistics'];
    $contentDetails = $video['contentDetails'];

    $durationSec = iso8601_to_seconds($contentDetails['duration']);
    $isLive = ($snippet['liveBroadcastContent'] ?? 'none') === 'live';
    $viewCount = $statistics['viewCount'] ?? 0;
    $likeCount = $statistics['likeCount'] ?? 0;
    $dislikeCount = get_dislike_count($videoId);
    $commentCount = isset($statistics['commentCount']) ? (int)$statistics['commentCount'] : 0;

    $channelId = $snippet['channelId'];
    $channelTitle = $snippet['channelTitle'];
    $thumbnailDefault = $snippet['thumbnails']['default']['url'] ?? '';
    $thumbnailHigh = $snippet['thumbnails']['high']['url'] ?? $thumbnailDefault;
    $thumbnailForWatch = '//i.ytimg.com/vi/' . $videoId . '/mqdefault.jpg';
    
    $channelData = youtube_api('channels', [
        'part' => 'snippet,statistics',
        'id' => $channelId
    ]);
    $channelThumb = $thumbnailDefault;
    $channelSubscriberCount = 0;
    if (!empty($channelData['items'])) {
        $ch = $channelData['items'][0];
        $channelThumb = $ch['snippet']['thumbnails']['default']['url']
            ?? $ch['snippet']['thumbnails']['medium']['url']
            ?? $thumbnailDefault;
        $channelSubscriberCount = (int)($ch['statistics']['subscriberCount'] ?? 0);
    }

    $relatedParams = [
        'part' => 'snippet',
        'channelId' => $channelId,
        'type' => 'video',
        'order' => 'date',
        'maxResults' => 20
    ];
    $relatedData = youtube_api('search', $relatedParams);
    $relatedVideos = [];
    if (!isset($relatedData['error'])) {
        $videoIds = [];
        $relatedItems = [];
        foreach ($relatedData['items'] as $item) {
            $vid = $item['id']['videoId'] ?? null;
            if ($vid && $vid != $videoId) {
                $videoIds[] = $vid;
                $relatedItems[$vid] = $item;
            }
        }
        $details = [];
        if (!empty($videoIds)) {
            $detailsData = youtube_api('videos', [
                'part' => 'contentDetails,statistics',
                'id' => implode(',', $videoIds)
            ]);
            foreach ($detailsData['items'] ?? [] as $v) {
                $details[$v['id']] = [
                    'duration' => iso8601_to_seconds($v['contentDetails']['duration']),
                    'viewCount' => $v['statistics']['viewCount'] ?? 0
                ];
            }
        }
        foreach ($relatedItems as $vid => $item) {
            $d = $details[$vid] ?? ['duration' => 0, 'viewCount' => 0];

            $relatedVideos[] = [
                'title' => $item['snippet']['title'],
                'thumbnail_info' => [
                    'url' => $item['snippet']['thumbnails']['default']['url'] ?? '',
                    'posy' => 0,
                    'posx' => 0,
                    'width' => 128,
                    'height' => 960,
                    'stitched' => 1,
                    'thumb_width' => 120,
                    'thumb_height' => 72
                ],
                'view_count_text' => $d['viewCount'] ? number_format($d['viewCount']) . ' views' : '',
                'duration' => format_duration($d['duration']),
                'watch_link' => '/watch?v=' . $vid . '&itct=' . random_ctp(),
                'encrypted_id' => $vid,
                'public_name' => $item['snippet']['channelTitle']
            ];
        }
    }
    if ($playlistId) {
        $plItemsData = youtube_api('playlistItems', [
            'part' => 'snippet',
            'playlistId' => $playlistId,
            'maxResults' => 50
        ]);
        foreach ($plItemsData['items'] ?? [] as $i => $it) {
            if (($it['snippet']['resourceId']['videoId'] ?? '') === $videoId) {
                $currentIndex = $i;
                break;
            }
        }
    }
    
    $xsrfToken = 'QUFFLUhqa2NMbUdKTDZlZWl4aFBIVnQwN3FyTmc2M0hwQXxBQ3Jtc0trX044MG5iMHl6T0VLU1ljSUJ2dzB5a2ExX0Z2b1M3UjBmcVZpdXNoWVZEbjNQNjJYMUZEalJOOVIzR3RNdzZSQmxtWjBKWHhueDNzZXQ4QVNkcUZaRlg2Vno2TVhIaURwVWlyYmxEbHJYdllqOXRBRjBKc3NRV2lPUTZaZ0MtMjJDVkFXTnJaTllYZVZFNm1fUFNsWk5jbDlUbEE=';
    $sentimentToken = 'QUFFLUhqbjk2am9lWVNjQTc5ZVdKSC1OVk1wQWY1VlB0UXxBQ3Jtc0treEVwblNJRFlrQ2xJNGlKM2dpSDFfQThkN18teV9SVFdzT1U5Z1lVQUhzRGlZbzJidl9yb0dnekJEdmFFbXppZWxBOXF3b0tKdm1IcTBDd0pfc3NzajdPRHpTVUh4WjJKS0RqRy1DRm5hVHNLYzVHYVJXRFh5V2JpSjZEVFRnNnlkNWdQZ0RyMzY4TjI3cHdkd25WWTZycFl6Qmc=';

    $commentContinuation = base64_encode(json_encode(['videoId' => $videoId]));

    $videoItem = [
        'item_type' => 'video_main_content',
        'video_id' => $videoId,
        'title' => fmt($snippet['title']),
        'view_count_text' => fmt(number_format($viewCount) . ' views'),
        'short_byline_text' => [
            'item_type' => 'formatted_string',
            'runs' => [
                [
                    'text' => $channelTitle,
                    'endpoint' => [
                        'click_tracking_params' => random_ctp(),
                        '_navigation_endpoint_type' => 'generic_url',
                        'url' => '/channel/' . $channelId
                    ]
                ]
            ]
        ],
        'menu' => [
            'button' => [
                'item_type' => 'button',
                'style' => 'overflow_button',
                'text' => fmt('More options'),
                'accessibility' => [
                    'label' => 'More options'
                ],
                'icon' => [
                    'icon_type' => 'more_vert',
                    'url' => '',
                    'width' => 24,
                    'height' => 24,
                    'thumb_width' => 24,
                    'thumb_height' => 24,
                    'posx' => 0,
                    'posy' => 0,
                    'stitched' => 0
                ],
                'is_disabled' => false
            ],
            'items' => [[
                'item_type' => 'menu_service_item',
                'is_disabled' => false,
                'service_endpoint' => [
                    'click_tracking_params' => random_ctp(),
                    '_service_endpoint_type' => 'playlist_edit',
                    'params' => [
                        'playlist_id' => 'WL',
                        'video_id' => $videoId,
                        'session_token' => 'QUFFLUhqblY1SFFiWEdCMlFTeEJCWm4xLXlFOUV6NnVyZ3xBQ3Jtc0trRGVUSEwwUHBlX0swR21IUHhjcjljaGI0ajVtODVpLW02dHN2SGdlLWVaaHJ6SDg4ZDhsNzdtU0NqX3JZOXYzUDd2ZWNGMk83UGIwRWE1eW9vcERFYnpXV3VfUk13SzhJOXAwWE53dENuSmZrcXhSZw=='
                    ],
                    'url' => '/playlist_edit_service?action_add_video=1',
                    'actions' => [['action' => 1]]
                ],
                'text' => fmt('Add to Watch Later')
            ]]
        ],
        'date_text' => fmt('Published on ' . date('M d, Y', strtotime($snippet['publishedAt']))),
        'description' => fmt($snippet['description'] ?? ''),
        'thumbnail' => [
            'url' => $channelThumb,
            'posy' => 0,
            'posx' => 0,
            'stitched' => 0,
            'thumb_width' => 88,
            'thumb_height' => 88
        ],
        'subscribe_button' => [
            'item_type' => 'subscribe_button',
            'subscribed' => false,
            'channel_id' => $channelId,
            'xsrf_token' => $xsrfToken,
            'subscriber_count_text' => fmt(number_format($channelSubscriberCount)),
            'long_subscriber_count_text' => fmt(number_format($channelSubscriberCount)) . 'subscribers',
            'unsubscribed_button_text' => fmt('Subscribe'),
            'subscribed_button_text' => fmt('Subscribed'),
            'service_endpoints' => [
                [
                    '_service_endpoint_type' => 'subscribe',
                    'url' => '/subscription_service?action_subscribe=1',
                    'click_tracking_params' => random_ctp(),
                    'params' => [
                        'session_token' => $xsrfToken,
                        'channel_ids' => $channelId
                    ]
                ],
                [
                    '_service_endpoint_type' => 'unsubscribe',
                    'url' => '/subscription_service?action_unsubscribe=1',
                    'click_tracking_params' => random_ctp(),
                    'params' => [
                        'session_token' => $xsrfToken,
                        'channel_ids' => $channelId
                    ]
                ]
            ],
            'type' => 'free',
            'style_type' => 'unknown',
            'enabled' => true
        ],
        'like_button' => [
            'item_type' => 'like_button',
            'like_count' => (int)$likeCount,
            'dislike_count' => (int)$dislikeCount,
            'like_count_with_like_text' => fmt($likeCount . ''),
            'dislike_count_with_dislike_text' => fmt($dislikeCount . ''),
            'like_count_text' => fmt($likeCount . ''),
            'dislike_count_text' => fmt($dislikeCount . ''),
            'xsrf_token' => $sentimentToken,
            'like_status' => 'indifferent',
            'target' => [
                'video_id' => $videoId,
                'playlist_id' => ''
            ]
        ],
        'allow_ratings' => true,
        'badges' => [],
        'owner_badges' => []
    ];

    $videoMainContent = [
        'item_type' => 'item_section',
        'contents' => [$videoItem],
        'continuations' => []
    ];
    
        $playlistPanel = null;
    if ($playlistId) {
        $plData = youtube_api('playlists', [
            'part' => 'snippet',
            'id' => $playlistId
        ]);
        $plSnippet = $plData['items'][0]['snippet'] ?? [];

        $plItemsData = youtube_api('playlistItems', [
            'part' => 'snippet',
            'playlistId' => $playlistId,
            'maxResults' => 50
        ]);
        $plItems = $plItemsData['items'] ?? [];

        $plVideoIds = array_map(function($i) {
            return $i['snippet']['resourceId']['videoId'];
        }, $plItems);

        $plDetails = [];
        if (!empty($plVideoIds)) {
            $detailsData = youtube_api('videos', [
                'part' => 'contentDetails,statistics',
                'id' => implode(',', $plVideoIds)
            ]);
            foreach ($detailsData['items'] ?? [] as $v) {
                $plDetails[$v['id']] = [
                    'duration' => iso8601_to_seconds($v['contentDetails']['duration']),
                    'viewCount' => $v['statistics']['viewCount'] ?? 0
                ];
            }
        }

        $panelVideos = [];
        $currentIndex = 0;

        foreach ($plItems as $idx => $item) {
            $vid = $item['snippet']['resourceId']['videoId'] ?? null;
            if (!$vid) continue;

            if ($vid === $videoId) {
                $currentIndex = $idx;
            }

            $d = $plDetails[$vid] ?? ['duration' => 0, 'viewCount' => 0];
            $durationStr = format_duration($d['duration']);
            $viewCountStr = $d['viewCount'] ? number_format($d['viewCount']) . ' views' : '';
            $thumbUrl = 'https://i.ytimg.com/vi/' . $vid . '/default.jpg';

            $panelVideos[] = [
                'item_type' => 'playlist_panel_video',
                'video_id' => $vid,
                'encrypted_id' => $vid,
                'title' => fmt($item['snippet']['title'] ?? ''),
                'short_byline' => fmt($item['snippet']['channelTitle'] ?? ''),
                'length' => fmt($durationStr),
                'view_count' => fmt($viewCountStr),
                'thumbnail' => [
                    'url' => $thumbUrl
                ],
                'endpoint' => [
                    'click_tracking_params' => random_ctp(),
                    '_navigation_endpoint_type' => 'generic_url',
                    'url' => '/watch?v=' . $vid . '&list=' . $playlistId . '&index=' . $idx
                ]
            ];
        }

        $playlistPanel = [
            'playlist_id' => $playlistId,
            'title_text' => fmt($plSnippet['title'] ?? 'Playlist'),
            'short_byline_text' => fmt($plSnippet['channelTitle'] ?? ''),
            'total_videos' => count($panelVideos),
            'current_index' => $currentIndex,
            'is_infinite' => false,
            'playlist_share_url' => 'https://m.youtube.com/watch?v=' . $videoId . '&list=' . $playlistId,
            'contents' => $panelVideos
        ];
    }

    $response = [
        'result' => 'ok',
        'conn' => 'wifi',
        'build_id' => 0,
        'content' => [
            'video' => [
                'title' => $snippet['title'],
                'watch_link' => '/watch?v=' . $videoId . ($playlistId ? '&list=' . $playlistId : ''),
                'length_seconds' => $durationSec,
                'encrypted_id' => $videoId,
                'comment_count' => $commentCount,
                'longform' => $durationSec > 600,
                'thumbnail_for_watch' => $thumbnailForWatch,
                'duration' => format_duration($durationSec),
            ],
            'video_main_content' => $videoMainContent,
            'playlist_panel' => $playlistPanel,
            'related_videos' => $relatedVideos,
            'comment_section' => [
                'item_type' => 'comment_section',
                'header' => [
                    'item_type' => 'comment_section_header',
                    'count_text' => [
                        'item_type' => 'formatted_string',
                        'runs' => [
                            ['bold' => true, 'text' => 'Comments'],
                            ['text' => ' • ' . $commentCount]
                        ]
                    ]
                ],
                'sharebox' => [
                    'item_type' => 'comment_simplebox',
                    'author_thumbnail' => [
                        'url' => '//s.ytimg.com/yts/img/avatar_32-vflI3ugzv.png',
                        'thumb_width' => 32,
                        'thumb_height' => 32,
                        'posx' => 0,
                        'posy' => 7,
                        'stitched' => 0
                    ],
                    'prepare_account_endpoint' => [
                        '_navigation_endpoint_type' => 'generic_url',
                        'click_tracking_params' => random_ctp(),
                        'url' => '/signin?next=%2Fwatch%3Fv%3D' . $videoId . '%26itct%3D' . random_ctp()
                    ],
                    'placeholder_text' => fmt('Add a public comment...'),
                    'submit_button' => [
                        'item_type' => 'button',
                        'style' => 1,
                        'is_disabled' => true,
                        'text' => fmt('Post'),
                        'tooltip' => '',
                        'service_endpoint' => [
                            '_service_endpoint_type' => 'comment_create',
                            'click_tracking_params' => random_ctp(),
                            'url' => '/comment_service?action_create=1',
                            'params' => [
                                'video_id' => $videoId,
                                'session_token' => $xsrfToken
                            ]
                        ]
                    ]
                ],
                'contents' => [],
                'continuations' => [
                    [
                        'item_type' => 'next_continuation_data',
                        'click_tracking_params' => random_ctp(),
                        'continuation' => $commentContinuation
                    ]
                ]
            ],
            'player_data' => [
                'playability' => 'PLAY_OK',
                'player_type' => 'desktop'
            ],
            'swfcfg' => [
                'html5' => true,
        'args' => [
            'video_id' => $videoId,
            'title' => $snippet['title'],
            'length_seconds' => (string)$durationSec,
            'view_count' => (string)$viewCount,
            'author' => $channelTitle,
            'ucid' => $channelId,
            'token' => '1',
            'enablejsapi' => 1,
            'allow_ratings' => '1',
            'allow_embed' => '1',
            'ps' => 'native',
            'c' => 'MWEB',
            'hl' => 'en_US',
            'plid' => 'AAUZQNas01T5hhAJ',
            'cl' => '96656890',
            'sourceid' => 'r',
            'url_encoded_fmt_stream_map' => 'url=http%3A%2F%2Flocalhost%3A8000%2Fstream%3Fv%3D' . $videoId . '&itag=18&type=video%2Fmp4%3B+codecs%3D%22avc1.42001E%2C+mp4a.40.2%22&quality=medium',

            'list' => $playlistId,
            'el' => 'embedded',
            'index' => (string)$currentIndex,
        ],
                'assets' => [
                    'js' => 'https://s.ytimg.com/yts/jsbin/html5player-en_US-vflPcWTEd/html5player.js',
                    'css' => 'https://s.ytimg.com/yts/cssbin/www-player-vflu9LRGK.css'
                ],
                'url' => 'http://s.ytimg.com/yts/swfbin/player-vflUp4RcX/watch_as3.swf',
                'params' => [
                    'allowfullscreen' => 'true',
                    'allowscriptaccess' => 'always',
                    'bgcolor' => '#000000'
                ],
                'attrs' => ['id' => 'movie_player'],
                'sts' => 16603,
                'min_version' => '8.0.0'
            ],
            'subscribe_xsrf_token' => $xsrfToken,
            'sentiment_xsrf_token' => $sentimentToken,
            'allow_comments' => true,
            'allow_ratings' => true,
            'should_prompt_merge_identity' => false,
            'next_url' => '',
            'pyv_content' => [
                'tag_for_child_directed' => false,
                'google_cust_gender' => '',
                'ad_host' => 'ca-host-pub-6085707526598399',
                'pyv_ad_channels' => 'yt_mpvid_prPak-usJH4MheiY+yt_cid_15370938+yt_no_3pas+yt_no_vatt+yt_no_ap+yt_no_isi+yt_no_ic+yt_no_360+ytdevice_2+ytdevicever_html5+afv_user_id_cGlph_maNfKQAXK2SlC7qA+afv_user_truthseekerscanada',
                'ad_host_tier_id' => '6138087',
                'core_dbp' => 'ChZZblNWTnd6SnktaXQzSnFjczlOUi13EAE',
                'show_pyv_in_related' => true,
                'google_cust_age' => ''
            ],
            'ad_instream' => [
                'clickthrough' => '',
                'title' => '',
                'encrypted_id' => '',
                'tracking' => ['impression' => ['http://pubads.g.doubleclick.net/pagead/adview?ai=BtrIEIYSKVYzeLcHZ-QOph5KYAZWs3YEHAAAAEAEgADgAWKWn-_lbYMme_YzkpLAUggEXY2EtcHViLTI2MTQ2NjYyNjE1Nzk3NDGyARh3d3cuZGNsay1kZWZhdWx0LXJlZi5jb226AQlnZnBfaW1hZ2XIAQnaASBodHRwOi8vd3d3LmRjbGstZGVmYXVsdC1yZWYuY29tL8ACAuACAOoCIjQwNjEvbW9iaS55dHB3YXRjaC5nYWRnZXRzYW5kZ2FtZXP4AvzRHpADpAOYA-ADqAMB0ASQTuAEAZAGAaAGINgGBNgHAA&sigh=KUKAh_ZHuI4&cid=5GhZkw&adurl=http://pagead2.googlesyndication.com/pagead/imgad/879366/dot.gif?1149026885']],
                'message' => '',
                'stream_url' => '',
                'companion_image' => '',
                'source' => '',
                'duration' => 0
            ]
        ]
    ];

    cache_set($cacheKey, $response);
    return $response;
}

// =============================================
// Watch comments controller
// =============================================
function handle_watch_comment($params) {
    $ctoken = $params['ctoken'] ?? null;
    if (!$ctoken) {
        return ['result' => 'error', 'message' => 'Missing ctoken'];
    }

    $decoded = base64_decode($ctoken);
    $data = json_decode($decoded, true);
    if (!$data || !isset($data['videoId'])) {
        return ['result' => 'error', 'message' => 'Invalid ctoken'];
    }

    $videoId = $data['videoId'];
    $pageToken = $data['pageToken'] ?? null;

    $commentsData = youtube_api('commentThreads', [
        'part' => 'snippet,replies',
        'videoId' => $videoId,
        'maxResults' => 20,
        'pageToken' => $pageToken
    ]);

    if (isset($commentsData['error'])) {
        return ['result' => 'error', 'message' => 'API error'];
    }

    $items = [];
    foreach ($commentsData['items'] as $thread) {
        $snippet = $thread['snippet'];
        $topComment = $snippet['topLevelComment'];
        $topSnippet = $topComment['snippet'];

        $comment = [
            'item_type' => 'comment',
            'content' => fmt($topSnippet['textDisplay']),
            'like_count' => (int)$topSnippet['likeCount'],
            'published_time' => fmt(format_relative_time($topSnippet['publishedAt'])),
            'author_thumbnail' => [
                'url' => $topSnippet['authorProfileImageUrl'],
                'thumb_width' => 32, 'thumb_height' => 32,
                'posx' => 0, 'posy' => 7, 'stitched' => 0
            ],
            'author' => fmt($topSnippet['authorDisplayName']),
            'author_endpoint' => [
                '_navigation_endpoint_type' => 'generic_url',
                'click_tracking_params' => random_ctp(),
                'url' => '/channel/' . $topSnippet['authorChannelId']['value']
            ],
            'is_liked' => false,
            'action_menu' => null
        ];

        $replies = [];
        if (isset($thread['replies'])) {
            foreach ($thread['replies']['comments'] as $reply) {
                $replySnippet = $reply['snippet'];
                $replies[] = [
                    'item_type' => 'comment',
                    'content' => fmt($replySnippet['textDisplay']),
                    'like_count' => (int)$replySnippet['likeCount'],
                    'published_time' => fmt(format_relative_time($replySnippet['publishedAt'])),
                    'author_thumbnail' => [
                        'url' => $replySnippet['authorProfileImageUrl'],
                        'thumb_width' => 32, 'thumb_height' => 32,
                        'posx' => 0, 'posy' => 7, 'stitched' => 0
                    ],
                    'author' => fmt($replySnippet['authorDisplayName']),
                    'author_endpoint' => [
                        '_navigation_endpoint_type' => 'generic_url',
                        'click_tracking_params' => random_ctp(),
                        'url' => '/channel/' . $replySnippet['authorChannelId']['value']
                    ],
                    'is_liked' => false,
                    'action_menu' => null
                ];
            }
        }

        $replyContinuations = [];

        $threadItem = [
            'item_type' => 'comment_thread',
            'comment' => $comment,
            'replies' => [
                'item_type' => 'comment_replies',
                'continuations' => $replyContinuations,
                'contents' => $replies
            ]
        ];
        $items[] = $threadItem;
    }

    $nextPageToken = $commentsData['nextPageToken'] ?? null;
    $nextContinuation = null;
    if ($nextPageToken) {
        $nextData = ['videoId' => $videoId, 'pageToken' => $nextPageToken];
        $nextContinuation = base64_encode(json_encode($nextData));
    }

    $response = [
        'result' => 'ok',
        'conn' => 'wifi',
        'build_id' => 0,
        'content' => [
            'continuation_contents' => [
                'item_type' => 'comment_section',
                'header' => [
                    'item_type' => 'comment_section_header',
                    'count_text' => [
                        'item_type' => 'formatted_string',
                        'runs' => [
                            ['text' => 'Comments', 'bold' => true],
                            ['text' => ' • ' . (isset($commentsData['pageInfo']['totalResults']) ? $commentsData['pageInfo']['totalResults'] : count($items))]
                        ]
                    ]
                ],
                'continuations' => $nextContinuation ? [
                    [
                        'item_type' => 'next_continuation_data',
                        'click_tracking_params' => random_ctp(),
                        'continuation' => $nextContinuation
                    ]
                ] : [],
                'contents' => $items
            ]
        ]
    ];

    return $response;
}

/** but client not using this */
function handle_comment_service($params) {
    $videoId = $params['video_id'] ?? '';
    if (!$videoId) return '<div>No video specified</div>';

    $cacheKey = 'comments_' . $videoId;
    if ($cached = cache_get($cacheKey)) return $cached;

    $comments = youtube_api('commentThreads', ['part' => 'snippet', 'videoId' => $videoId, 'maxResults' => 20]);
    $html = '<div id="comments">';
    foreach ($comments['items'] ?? [] as $thread) {
        $comment = $thread['snippet']['topLevelComment']['snippet'];
        $html .= '<div class="comment"><b>' . htmlspecialchars($comment['authorDisplayName']) . '</b><p>' . htmlspecialchars($comment['textDisplay']) . '</p></div>';
    }
    $html .= '</div>';
    cache_set($cacheKey, $html);
    return $html;
}

// =============================================
// guide
// =============================================
function handle_guide_ajax($params) {
    $cacheKey = 'guide_ajax';
    if ($cached = cache_get($cacheKey)) return $cached;

    $items = [];
    $items[] = [
        'item_type' => 'guide_section',
        'formatted_title' => ['item_type' => 'formatted_string', 'runs' => []],
        'items' => [
            [
                'item_type' => 'guide_entry',
                'formatted_title' => ['item_type' => 'formatted_string', 'runs' => [['text' => 'Home']]],
                'navigation_endpoint' => [
                    'url' => '/',
                    '_command_type' => 'generic_url',
                    'click_tracking_params' => 'CBEQtSwYACITCIDq34DbytcCFcEkfgodVgQBrzIIZy1zeXN0ZW0='
                ],
                'thumbnail' => (object)[]
            ],
            [
                'item_type' => 'guide_entry',
                'formatted_title' => ['item_type' => 'formatted_string', 'runs' => [['text' => 'Trending']]],
                'navigation_endpoint' => [
                    'url' => '/feed/trending',
                    '_command_type' => 'generic_url',
                    'click_tracking_params' => 'CBAQtSwYASITCIDq34DbytcCFcEkfgodVgQBrzIKZy10cmVuZGluZw=='
                ],
                'thumbnail' => (object)[]
            ],
            [
                'item_type' => 'guide_entry',
                'formatted_title' => ['item_type' => 'formatted_string', 'runs' => [['text' => 'History']]],
                'navigation_endpoint' => [
                    'url' => '/feed/history',
                    '_command_type' => 'generic_url',
                    'click_tracking_params' => 'CA8QtSwYAiITCIDq34DbytcCFcEkfgodVgQBrzIKZy1wZXJzb25hbA=='
                ],
                'thumbnail' => (object)[]
            ],
            [
                'item_type' => 'guide_entry',
                'formatted_title' => ['item_type' => 'formatted_string', 'runs' => [['text' => 'Get YouTube Red']]],
                'navigation_endpoint' => [
                    'url' => '/red',
                    '_command_type' => 'generic_url',
                    'click_tracking_params' => 'CA4QtSwYAyITCIDq34DbytcCFcEkfgodVgQBrw=='
                ],
                'thumbnail' => (object)[]
            ]
        ]
    ];

    $bestOfItems = [
        ['Music', 'UC-9-kyTW8ZkZNDHQJ6FgpwQ', 'CAwQtSwYACITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', '//i.ytimg.com/i/-9-kyTW8ZkZNDHQJ6FgpwQ/1.jpg'],
        ['Sports', 'UCEgdi0XIXXZ-qJOFPf4JSKw', 'CAsQtSwYASITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', '//i.ytimg.com/i/Egdi0XIXXZ-qJOFPf4JSKw/1.jpg'],
        ['Gaming', 'UCOpNcN46UbXVtpKMrmU4Abg', 'CAoQtSwYAiITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', '//i.ytimg.com/i/OpNcN46UbXVtpKMrmU4Abg/1.jpg'],
        ['Films', 'UClgRkhTL3_hImCAmdLfDE4g', 'CAkQtSwYAyITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', '//i.ytimg.com/i/lgRkhTL3_hImCAmdLfDE4g/1.jpg'],
        ['TV Shows', 'UCl8dMTqDrJQ0c8y23UBu4kQ', 'CAgQtSwYBCITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', 'https://yt3.ggpht.com/-hFxEr8QHrvM/AAAAAAAAAAI/AAAAAAAAAAA/REjjL0X3gIs/s88-c-k-no-mo-rj-c0xffffff/photo.jpg'],
        ['News', 'UCYfdidRxbB8Qhf0Nx7ioOYw', 'CAcQtSwYBSITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', '//i.ytimg.com/i/YfdidRxbB8Qhf0Nx7ioOYw/1.jpg'],
        ['Live', 'UC4R8DWoMoI7CAwX8_LjQHig', 'CAYQtSwYBiITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', '//i.ytimg.com/i/4R8DWoMoI7CAwX8_LjQHig/1.jpg'],
        ['Spotlight', 'UCBR8-60-B28hp2BmDPdntcQ', 'CAUQtSwYByITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', 'https://yt3.ggpht.com/-dL2jeHlm2Ok/AAAAAAAAAAI/AAAAAAAAAAA/ZCMMkRj-hrw/s88-c-k-no-mo-rj-c0xffffff/photo.jpg'],
        ['360° Video', 'UCzuqhhs6NWbgTzMuM09WKDQ', 'CAQQtSwYCCITCIDq34DbytcCFcEkfgodVgQBrzIJZy1jaGFubmVs', '//i.ytimg.com/i/zuqhhs6NWbgTzMuM09WKDQ/1.jpg'],
    ];
    $bestOfEntries = [];
    foreach ($bestOfItems as $data) {
        list($label, $channelId, $ctp, $thumbUrl) = $data;
        $bestOfEntries[] = [
            'item_type' => 'guide_entry',
            'formatted_title' => ['item_type' => 'formatted_string', 'runs' => [['text' => $label]]],
            'navigation_endpoint' => [
                'url' => '/channel/' . $channelId,
                '_command_type' => 'generic_url',
                'click_tracking_params' => $ctp
            ],
            'thumbnail' => [
                'thumb_width' => 0,
                'posx' => 0,
                'posy' => 0,
                'thumb_height' => 0,
                'url' => $thumbUrl,
                'stitched' => 0
            ]
        ];
    }
    $items[] = [
        'item_type' => 'guide_section',
        'formatted_title' => ['item_type' => 'formatted_string', 'runs' => [['text' => 'Best of YouTube']]],
        'items' => $bestOfEntries
    ];

    $items[] = [
        'item_type' => 'guide_section',
        'formatted_title' => ['item_type' => 'formatted_string', 'runs' => []],
        'items' => [
            [
                'item_type' => 'guide_entry',
                'formatted_title' => ['item_type' => 'formatted_string', 'runs' => [['text' => 'Browse channels']]],
                'navigation_endpoint' => [
                    'url' => '/channels',
                    '_command_type' => 'generic_url',
                    'click_tracking_params' => 'CAIQtSwYACITCIDq34DbytcCFcEkfgodVgQBrzIIZy1tYW5hZ2U='
                ],
                'thumbnail' => [
                    'thumb_width' => 35,
                    'posx' => 0,
                    'posy' => 7,
                    'thumb_height' => 35,
                    'url' => '//s.ytimg.com/yts/img/innertube/guide/add_channel_guide-vflSJDanE.png',
                    'stitched' => 0
                ]
            ]
        ]
    ];

    $response = [
        'result' => 'ok',
        'conn' => 'wifi',
        'build_id' => 0,
        'timestamp' => time(),
        'csn' => 'q4IRWpGUB8nL-wPn64DIAw', // можно генерировать свой
        'content' => [
            'guide_response' => [
                'items' => $items,
                'footer' => null
            ],
            'innertube_guide_error' => null
        ]
    ];

    cache_set($cacheKey, $response);
    return $response;
}

function handle_list_ajax($params) {
    $list = $params['list'] ?? '';
    if (!$list) {
        return [
            'title' => '',
            'description' => '',
            'author' => '',
            'loop' => false,
            'index' => 0,
            'video' => []
        ];
    }

    $cacheKey = 'list_ajax_v5_' . $list;
    if ($cached = cache_get($cacheKey)) return $cached;

    $plData = youtube_api('playlists', ['part' => 'snippet', 'id' => $list]);
    $plSnippet = $plData['items'][0]['snippet'] ?? [];

    $itemsData = youtube_api('playlistItems', [
        'part' => 'snippet',
        'playlistId' => $list,
        'maxResults' => 50
    ]);
    $items = $itemsData['items'] ?? [];
    $videoIds = array_map(function($i) {
        return $i['snippet']['resourceId']['videoId'];
    }, $items);

    $details = [];
    if (!empty($videoIds)) {
        $d = youtube_api('videos', [
            'part' => 'contentDetails,statistics,snippet',
            'id' => implode(',', $videoIds)
        ]);
        foreach ($d['items'] ?? [] as $v) {
            $details[$v['id']] = [
                'duration' => iso8601_to_seconds($v['contentDetails']['duration']),
                'channelTitle' => $v['snippet']['channelTitle'] ?? ''
            ];
        }
    }

    $videos = [];
    foreach ($items as $item) {
        $vid = $item['snippet']['resourceId']['videoId'] ?? null;
        if (!$vid) continue;

        $dur = $details[$vid]['duration'] ?? 0;
        $author = $details[$vid]['channelTitle']
            ?? $item['snippet']['channelTitle']
            ?? '';

        $videos[] = [
            'encrypted_id' => $vid,
            'title' => $item['snippet']['title'] ?? '',
            'author' => $author,
            'length_seconds' => (int)$dur,
            'iurl' => 'https://i.ytimg.com/vi/' . $vid . '/default.jpg',
            'iurlhq' => 'https://i.ytimg.com/vi/' . $vid . '/hqdefault.jpg'
        ];
    }

    $response = [
        'title' => $plSnippet['title'] ?? 'Playlist',
        'description' => $plSnippet['description'] ?? '',
        'author' => $plSnippet['channelTitle'] ?? '',
        'loop' => false,
        'index' => 0,
        'video' => $videos
    ];

    cache_set($cacheKey, $response);
    return $response;
}

// =============================================
// Helper for time
// =============================================
function format_relative_time($publishedAt) {
    $now = new DateTime();
    $date = new DateTime($publishedAt);
    $diff = $now->diff($date);
    if ($diff->y > 0) {
        return $diff->y . ' year' . ($diff->y > 1 ? 's' : '') . ' ago';
    } elseif ($diff->m > 0) {
        return $diff->m . ' month' . ($diff->m > 1 ? 's' : '') . ' ago';
    } elseif ($diff->d > 0) {
        if ($diff->d >= 7) {
            $weeks = floor($diff->d / 7);
            return $weeks . ' week' . ($weeks > 1 ? 's' : '') . ' ago';
        }
        return $diff->d . ' day' . ($diff->d > 1 ? 's' : '') . ' ago';
    } elseif ($diff->h > 0) {
        return $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . ' ago';
    } elseif ($diff->i > 0) {
        return $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . ' ago';
    } else {
        return 'Just now';
    }
}

function handle_generic() {
    return ['result' => 'ok', 'conn' => 'wifi', 'build_signature' => 'en:0', 'signed_in_username' => '', 'build_id' => 0, 'content' => []];
}

// =============================================
// Router
// =============================================
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$params = $_GET;
$response = null;

if (strpos($path, '/channel/') === 0) {
    $parts = explode('/', trim($path, '/'));
    $channelId = $parts[1] ?? '';
    if ($channelId) {
        $_GET['browse_id'] = $channelId;
        $response = handle_browse($_GET);
        header('Content-Type: application/json; charset=utf-8');
        echo ")]}'" . json_encode($response);
        exit;
    }
}

switch ($path) {
    case '/':
        if (IS_TABLET) {
            readfile('tablet.html');
        } else {
            readfile('index.html');
        }
        break;
    case '/feed':
        $response = handle_feed($params);
        break;
    case '/results':
        $response = handle_results($params);
        break;
    case '/browse':
        $response = handle_browse($params);
        break;
    case '/playlist':
        $response = handle_playlist($params);
        break;
    case '/watch':
        $response = handle_watch($params);
        break;
    case '/watch_comment':
        $response = handle_watch_comment($params);
        break;
    case '/comment_service':
        $html = handle_comment_service($params);
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        exit;
    case '/guide_ajax':
        $response = handle_guide_ajax($params);
        break;
    case '/list_ajax':
        $response = handle_list_ajax($params);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($response);
        exit;
    case '/stream':
         require 'stream.php';
         break;
    default:
        $response = handle_generic();
        break;
}

if (isset($response)) {
    header('Content-Type: application/json; charset=utf-8');
    echo ")]}'" . json_encode($response);
}
<?php

use Wert1209yt\YtGateway;

@set_time_limit(0);
@ini_set('max_execution_time', '0');
@ini_set('memory_limit', '512M');
@ini_set('zlib.output_compression', '0');

ignore_user_abort(true);

while (ob_get_level() > 0) ob_end_clean();

YtGateway::$ffmpegBin = '/data/data/com.termux/files/usr/bin/ffmpeg';
YtGateway::$cacheDir  = '';

if (!isset($_GET['v'])) {
    header("HTTP/1.1 400 Bad Request");
    die("No video ID provided");
}

$videoId = $_GET['v'];

$targetItag = 18;

YtGateway::stream($videoId, $targetItag);
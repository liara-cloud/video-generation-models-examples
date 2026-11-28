<?php

require_once __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

set_time_limit(0);

try {
    $dotenv = Dotenv::createImmutable(__DIR__);
    $dotenv->load();

    $dotenv->required([
        'BASE_URL',
        'LIARA_API_KEY',
        'VIDEO_MODEL_NAME'
    ])->notEmpty();

    $baseURL = rtrim($_ENV['BASE_URL'], '/');
    $apiKey = $_ENV['LIARA_API_KEY'];
    $model = $_ENV['VIDEO_MODEL_NAME'];

    $client = new Client([
        'timeout' => 660,
        'connect_timeout' => 30,
        'allow_redirects' => false,
        'headers' => [
            'Authorization' => 'Bearer ' . $apiKey
        ]
    ]);

    $response = $client->post($baseURL . '/videos', [
        'json' => [
            'model' => $model,
            'prompt' => 'A cat walking on a beach at sunset'
        ]
    ]);

    if ($response->getStatusCode() !== 200 &&
        $response->getStatusCode() !== 201) {
        throw new RuntimeException('Unexpected generation status.');
    }

    $result = json_decode(
        (string) $response->getBody(),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    print_r($result);

    echo 'Cost (Toman): ' .
        ($result['usage']['total_cost_toman'] ?? 'Unknown') .
        PHP_EOL;

    if (empty($result['liara_video_url'])) {
        throw new RuntimeException('Video URL not found.');
    }

    $baseUri = new Uri($baseURL);

    $origin = $baseUri
        ->withPath('/')
        ->withQuery('')
        ->withFragment('');

    $videoURL = UriResolver::resolve(
        $origin,
        new Uri($result['liara_video_url'])
    );

    if (
        $videoURL->getScheme() !== $origin->getScheme() ||
        $videoURL->getHost() !== $origin->getHost() ||
        $videoURL->getPort() !== $origin->getPort() ||
        $videoURL->getUserInfo() !== ''
    ) {
        throw new RuntimeException('Unexpected download origin.');
    }

    $outputPath = __DIR__ . '/output.mp4';
    $tempPath = $outputPath . '.part';

    try {
        $video = $client->get((string) $videoURL, [
            'sink' => $tempPath
        ]);

        $video->getBody()->close();

        if ($video->getStatusCode() !== 200) {
            throw new RuntimeException('Video download failed.');
        }

        if (!rename($tempPath, $outputPath)) {
            throw new RuntimeException('Could not save video.');
        }
    } finally {
        if (is_file($tempPath)) {
            unlink($tempPath);
        }
    }

    echo 'Video saved: ' . $outputPath . PHP_EOL;

} catch (Throwable $error) {
    fwrite(STDERR, 'Error: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

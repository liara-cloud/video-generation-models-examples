<?php

require_once __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use OpenAI\Transporters\HttpTransporter;
use OpenAI\ValueObjects\ApiKey;
use OpenAI\ValueObjects\Transporter\BaseUri;
use OpenAI\ValueObjects\Transporter\Headers;
use OpenAI\ValueObjects\Transporter\Payload;
use OpenAI\ValueObjects\Transporter\QueryParams;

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

    $httpClient = new Client([
        'timeout' => 660,
        'connect_timeout' => 30,
        'allow_redirects' => false,
        'http_errors' => true
    ]);

    $headers = Headers::withAuthorization(
        ApiKey::from($apiKey)
    );

    $openai = new HttpTransporter(
        $httpClient,
        BaseUri::from($baseURL),
        $headers,
        QueryParams::create(),
        fn ($request) => $httpClient->send(
            $request,
            ['stream' => true]
        )
    );

    $response = $openai->requestObject(
        Payload::create('videos', [
            'model' => $model,
            'prompt' => 'a man dancing in the rain, cinematic lighting',
        ])
    );

    $result = $response->data();

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ) . PHP_EOL;

    echo 'Cost (Toman): ' .
        ($result['usage']['total_cost_toman'] ?? 'Unknown') .
        PHP_EOL;

    if (empty($result['liara_video_url'])) {
        throw new RuntimeException('Video URL not found.');
    }

    $baseUri = new Uri($baseURL);

    $origin = $baseUri
        ->withPath('')
        ->withQuery('')
        ->withFragment('');

    $videoURL = UriResolver::resolve(
        $origin->withPath('/'),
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

    $downloadClient = new HttpTransporter(
        $httpClient,
        BaseUri::from((string) $origin),
        $headers,
        QueryParams::create(),
        fn ($request) => $httpClient->send(
            $request,
            ['stream' => true]
        )
    );

    $resource = ltrim($videoURL->getPath(), '/');

    if ($videoURL->getQuery() !== '') {
        $resource .= '?' . $videoURL->getQuery();
    }

    $video = $downloadClient->requestStream(
        Payload::list($resource)
    );

    if ($video->getStatusCode() !== 200) {
        throw new RuntimeException('Video download failed.');
    }

    $body = $video->getBody();
    $tempPath = __DIR__ . '/output.mp4.part';
    $outputPath = __DIR__ . '/output.mp4';

    try {
        $file = fopen($tempPath, 'wb');

        if ($file === false) {
            throw new RuntimeException('Cannot open output file.');
        }

        try {
            while (!$body->eof()) {
                $chunk = $body->read(8192);

                if (fwrite($file, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Cannot write video.');
                }
            }
        } finally {
            fclose($file);
        }

        if (!rename($tempPath, $outputPath)) {
            throw new RuntimeException('Cannot save video.');
        }
    } finally {
        $body->close();

        if (is_file($tempPath)) {
            unlink($tempPath);
        }
    }

    echo 'Video saved: output.mp4' . PHP_EOL;

} catch (Throwable $error) {
    fwrite(STDERR, 'Error: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

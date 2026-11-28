#pragma warning disable OPENAI001

using OpenAI;
using OpenAI.Videos;
using System.ClientModel;
using System.ClientModel.Primitives;
using System.Text.Json;
using System.Net.Http.Headers;
using dotenv.net;

DotEnv.Load();

try
{
    string baseURL = GetEnv("BASE_URL").TrimEnd('/');
    string apiKey = GetEnv("LIARA_API_KEY");
    string model = GetEnv("VIDEO_MODEL_NAME");

    OpenAIClient openai = new(
        new ApiKeyCredential(apiKey),
        new OpenAIClientOptions
        {
            Endpoint = new Uri(baseURL),
            NetworkTimeout = TimeSpan.FromSeconds(660),
            RetryPolicy = new ClientRetryPolicy(maxRetries: 0)
        }
    );

    VideoClient client = openai.GetVideoClient();

    var payload = new
    {
        model = model,
        prompt = "A cat walking on a beach at sunset"
    };

    using BinaryContent content = BinaryContent.Create(
        BinaryData.FromObjectAsJson(payload)
    );

    ClientResult response = await client.CreateVideoAsync(
        content,
        "application/json"
    );

    BinaryData rawResponse = response.GetRawResponse().Content;

    using JsonDocument document = JsonDocument.Parse(
        rawResponse.ToString()
    );

    JsonElement result = document.RootElement;

    Console.WriteLine(JsonSerializer.Serialize(
        result,
        new JsonSerializerOptions
        {
            WriteIndented = true
        }
    ));

    if (
        result.TryGetProperty("usage", out var usage) &&
        usage.ValueKind == JsonValueKind.Object &&
        usage.TryGetProperty("total_cost_toman", out var cost)
    )
    {
        Console.WriteLine($"Cost (Toman): {cost}");
    }

    if (
        !result.TryGetProperty("liara_video_url", out var videoPath) ||
        videoPath.ValueKind != JsonValueKind.String ||
        string.IsNullOrWhiteSpace(videoPath.GetString())
    )
    {
        throw new Exception("Video URL not found.");
    }

    Uri origin = new Uri(
        new Uri(baseURL).GetLeftPart(UriPartial.Authority)
    );

    Uri videoURL = new Uri(origin, videoPath.GetString()!);

    if (
        videoURL.Host != origin.Host ||
        videoURL.Scheme != origin.Scheme ||
        videoURL.Port != origin.Port ||
        !string.IsNullOrEmpty(videoURL.UserInfo)
    )
    {
        throw new Exception("Unexpected video download origin.");
    }

    using var handler = new HttpClientHandler
    {
        AllowAutoRedirect = false
    };

    using var httpClient = new HttpClient(handler)
    {
        Timeout = TimeSpan.FromSeconds(660)
    };

    httpClient.DefaultRequestHeaders.Authorization =
        new AuthenticationHeaderValue("Bearer", apiKey);

    using var cancellation = new CancellationTokenSource(
        TimeSpan.FromSeconds(660)
    );

    using var video = await httpClient.GetAsync(
        videoURL,
        HttpCompletionOption.ResponseHeadersRead,
        cancellation.Token
    );

    video.EnsureSuccessStatusCode();

    string outputPath = Path.GetFullPath("output.mp4");
    string tempPath = outputPath + ".part";

    try
    {
        await using (var file = File.Create(tempPath))
        {
            await video.Content.CopyToAsync(
                file,
                cancellation.Token
            );
        }

        File.Move(tempPath, outputPath, overwrite: true);
    }
    finally
    {
        if (File.Exists(tempPath))
        {
            File.Delete(tempPath);
        }
    }

    Console.WriteLine($"Video saved: {outputPath}");
}
catch (Exception error)
{
    Console.Error.WriteLine($"Error: {error.Message}");
    Environment.ExitCode = 1;
}

static string GetEnv(string name)
{
    string? value = Environment.GetEnvironmentVariable(name);

    if (string.IsNullOrWhiteSpace(value))
    {
        throw new Exception($"Missing environment variable: {name}");
    }

    return value;
}

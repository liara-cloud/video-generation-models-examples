require('dotenv').config();

const OpenAI = require('openai');
const { writeFile } = require('fs/promises');

const openai = new OpenAI({
    baseURL: process.env.BASE_URL,
    apiKey: process.env.LIARA_API_KEY,
    timeout: 660000,
    maxRetries: 0,
});

async function main() {
    const result = await openai.post('/videos', {
        body: {
            model: process.env.VIDEO_MODEL_NAME,
            prompt: 'A cat walking on a beach at sunset',
        },
    });

    console.log('Generation result:', result);
    console.log('Total cost (Toman):', result.usage?.total_cost_toman);

    if (!result.liara_video_url) {
        throw new Error('Video URL not found in the response.');
    }

    const videoURL = new URL(
        result.liara_video_url,
        new URL(process.env.BASE_URL).origin
    );

    if (videoURL.origin !== new URL(process.env.BASE_URL).origin) {
        throw new Error('Unexpected video download origin.');
    }

    const video = await openai.get(videoURL.href).asResponse();

    await writeFile(
        'output.mp4',
        Buffer.from(await video.arrayBuffer())
    );

    console.log('Video saved successfully: output.mp4');
}

main().catch((error) => {
    console.error('Error:', error.message);
    process.exitCode = 1;
});
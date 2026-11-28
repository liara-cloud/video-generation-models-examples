import os
import json
import httpx

from pathlib import Path
from urllib.parse import urljoin, urlsplit
from dotenv import load_dotenv
from openai import OpenAI

load_dotenv()

BASE_URL = os.environ["BASE_URL"]
API_KEY = os.environ["LIARA_API_KEY"]
MODEL_NAME = os.environ["VIDEO_MODEL_NAME"]

client = OpenAI(
    base_url=BASE_URL,
    api_key=API_KEY,
    timeout=660.0,
    max_retries=0,
)


def main():
    result = client.post(
        "/videos",
        cast_to=object,
        body={
            "model": MODEL_NAME,
            "prompt": "A dog dancing with a cat",
        },
    )

    print(json.dumps(result, indent=4, ensure_ascii=False))

    cost = result.get("usage", {}).get("total_cost_toman")
    print(f"Cost (Toman): {cost}")

    video_path = result.get("liara_video_url")

    if not video_path:
        raise RuntimeError("Video URL not found.")

    base = urlsplit(BASE_URL)
    origin = f"{base.scheme}://{base.netloc}"
    video_url = urljoin(origin + "/", video_path)

    target = urlsplit(video_url)

    if (
        target.scheme != base.scheme
        or target.netloc != base.netloc
    ):
        raise RuntimeError("Unexpected video download origin.")

    output_path = Path("output.mp4")
    temp_path = Path("output.mp4.part")

    try:
        with httpx.stream(
            "GET",
            video_url,
            headers={
                "Authorization": f"Bearer {API_KEY}",
            },
            timeout=660.0,
            follow_redirects=False,
        ) as response:
            response.raise_for_status()

            with temp_path.open("wb") as file:
                for chunk in response.iter_bytes():
                    file.write(chunk)

        temp_path.replace(output_path)

    finally:
        temp_path.unlink(missing_ok=True)

    print(f"Video saved: {output_path.resolve()}")


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(f"Error: {error}")
        raise SystemExit(1)
    finally:
        client.close()

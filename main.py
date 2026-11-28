import os
import json

from pathlib import Path
from urllib.parse import urljoin, urlsplit
from dotenv import load_dotenv
from openai import OpenAI, DefaultHttpxClient

load_dotenv()

client = OpenAI(
    base_url=os.environ["BASE_URL"],
    api_key=os.environ["LIARA_API_KEY"],
    timeout=660.0,
    max_retries=0,
    http_client=DefaultHttpxClient(
        follow_redirects=False
    ),
)


def main():
    result = client.post(
        "/videos",
        cast_to=dict,
        body={
            "model": os.environ["VIDEO_MODEL_NAME"],
            "prompt": "A cat fighting a dog on stage",
        },
    )

    print(json.dumps(result, indent=4))

    print(
        "Cost (Toman):",
        (result.get("usage") or {}).get("total_cost_toman")
    )

    video_path = result.get("liara_video_url")

    if not video_path:
        raise RuntimeError("Video URL not found.")

    base = urlsplit(os.environ["BASE_URL"])
    origin = f"{base.scheme}://{base.netloc}"
    video_url = urljoin(origin + "/", video_path)

    target = urlsplit(video_url)

    if (
        target.scheme != base.scheme
        or target.netloc != base.netloc
    ):
        raise RuntimeError("Unexpected video download origin.")

    video = client.get(
        video_url,
        cast_to=bytes,
    )

    Path("output.mp4").write_bytes(video)

    print("Video saved: output.mp4")


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(f"Error: {error}")
        raise SystemExit(1)
    finally:
        client.close()

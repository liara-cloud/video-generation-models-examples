package main

import (
	"context"
	"encoding/json"
	"fmt"
	"log"
	"net/http"
	"net/url"
	"os"
	"strings"
	"time"

	"github.com/joho/godotenv"
	"github.com/openai/openai-go/v3"
	"github.com/openai/openai-go/v3/option"
)

func main() {
	if err := godotenv.Load(); err != nil {
		log.Fatal("Error loading .env file: ", err)
	}

	baseURL := getEnv("BASE_URL")
	apiKey := getEnv("LIARA_API_KEY")
	model := getEnv("VIDEO_MODEL_NAME")

	base, err := url.Parse(baseURL)
	if err != nil || base.Scheme != "https" || base.Host == "" || base.User != nil {
		log.Fatal("Invalid Base URL")
	}

	httpClient := &http.Client{
		Timeout: 660 * time.Second,
		CheckRedirect: func(req *http.Request, via []*http.Request) error {
			return http.ErrUseLastResponse
		},
	}

	client := openai.NewClient(
		option.WithBaseURL(strings.TrimRight(baseURL, "/")+"/"),
		option.WithAPIKey(apiKey),
		option.WithRequestTimeout(660*time.Second),
		option.WithMaxRetries(0),
		option.WithHTTPClient(httpClient),
	)

	prompt := `A cinematic 30-second action sequence in a misty Japanese wetland. An orange tabby cat with a white chest, white paws, and intense green-gold eyes wears a traditional woven straw conical kasa hat and a small katana strapped diagonally across its back with a leather harness. A thin stalk of dry reed hangs from its mouth like a toothpick. Overcast gray sky, dense tall beige reeds, moss-covered rocks, damp earth, light fog, muted earthy palette, filmic grain, shallow depth of field, motion blur on fast movement.

Opening close-up: the cat sits in profile on a mossy rock, hat low over its eyes, looking off to the side. It slowly turns its head to face the camera with a calm, knowing stare.

Cut to a tracking shot as the cat walks then sprints toward camera from behind a large mossy boulder, hat bouncing, tail up, reeds parting.

Two black-clad ninjas in full face-covering outfits appear in the reeds. The cat weaves between them at high speed, sword flashing, kicking up dirt and leaves. Low-angle ground-level shots with heavy motion blur as the cat dashes past.

The cat drops low and sprints through a dense bamboo-like reed tunnel, hat almost covering its face, then bursts out and leaps high into the air, body stretched, sword on its back, spinning against the gray sky.

Mid-air flips and corkscrew jumps through tall swaying reeds. One shot from below as the cat silhouettes against the overcast sky. Another as it twists and lands rolling on the wet grass.

A ninja swings a katana; the cat dodges in mid-air, hat flying slightly off-center. Quick cuts of the cat running, sliding, leaping again.

The cat soars high one last time and lands on the bow of a small dark wooden rowboat floating on a still, misty lake. Ripples spread. Several ninjas leap from the reed bank toward the boat in dramatic slow-motion, swords drawn, bodies mid-jump.

The cat lands in a low, wide stance on the wet wooden planks, front paws planted, staring straight into the camera. Hat slightly tilted. It then walks slowly and confidently forward along the center of the boat toward the lens, sword still on its back, expression unreadable and slightly menacing. Background reeds and fogged water. Distant ninjas splash or fall behind it.

Cinematic camera work throughout: mix of locked-off portraits, low tracking shots, handheld chase energy, dramatic low angles, overhead flips, and a final slow push-in on the cat’s face. Natural overcast lighting, soft fog, wet surfaces, photorealistic fur and fabric texture, 24fps film look, slightly desaturated, epic yet slightly absurd tone. No dialogue, only wind, rustling reeds, splashes, and distant sword sounds.`

	payload := map[string]any{
		"model":  model,
		"prompt": prompt,
	}

	var result map[string]any

	err = client.Post(
		context.Background(),
		"videos",
		payload,
		&result,
	)
	if err != nil {
		log.Fatal("Video generation failed: ", err)
	}

	formatted, err := json.MarshalIndent(result, "", "    ")
	if err != nil {
		log.Fatal(err)
	}

	fmt.Println(string(formatted))

	if usage, ok := result["usage"].(map[string]any); ok {
		fmt.Println("Cost (Toman):", usage["total_cost_toman"])
	}

	videoPath, ok := result["liara_video_url"].(string)
	if !ok || videoPath == "" {
		log.Fatal("Video URL not found.")
	}

	origin := &url.URL{
		Scheme: base.Scheme,
		Host:   base.Host,
		Path:   "/",
	}

	videoURL, err := origin.Parse(videoPath)
	if err != nil {
		log.Fatal("Invalid video URL: ", err)
	}

	if videoURL.Scheme != origin.Scheme || videoURL.Host != origin.Host || videoURL.User != nil {
		log.Fatal("Unexpected video download origin.")
	}

	var video []byte
	var response *http.Response

	err = client.Get(
		context.Background(),
		videoURL.RequestURI(),
		nil,
		&video,
		option.WithBaseURL(origin.String()),
		option.WithHeader("Accept", "video/mp4"),
		option.WithResponseInto(&response),
	)
	if err != nil {
		log.Fatal("Video download failed: ", err)
	}

	if response == nil || response.StatusCode != http.StatusOK {
		log.Fatal("Unexpected video download status.")
	}

	if len(video) == 0 {
		log.Fatal("Downloaded video is empty.")
	}

	err = os.WriteFile("output.mp4", video, 0644)
	if err != nil {
		log.Fatal("Could not save video: ", err)
	}

	fmt.Println("Video saved: output.mp4")
}

func getEnv(name string) string {
	value := strings.TrimSpace(os.Getenv(name))
	if value == "" {
		log.Fatal("Missing environment variable: ", name)
	}
	return value
}
# Scoreboard

A cheerful, lightweight quiz scoreboard for workshop groups. A host creates a question, shares a room code or link, and participants submit their name and answer. The board ranks them by how quickly they submitted — answers are not graded.

## Deploy on Render

1. Push this repository to GitHub.
2. In Render, choose **New → Blueprint** and connect this repository. Render reads `render.yaml`, builds the PHP Docker image, and creates a 1 GB persistent disk for SQLite.
3. Confirm creation of the `scoreboard` web service. After the first deploy finishes, open its `onrender.com` URL.
4. Choose **Start a new quiz**, enter a question, and create the room. Share the room code or invite link with participants.

The SQLite file lives at `/var/data/scoreboard.sqlite` on the persistent disk. The container entrypoint sets the mounted directory's ownership and permissions for Apache/PHP before starting the web server. The database survives deploys and restarts. No Supabase account, API keys, or manual schema setup is needed. The persistent disk requires a paid Render web service plan; the Blueprint uses the Starter plan.

## Run locally

Requires PHP 8.3+ with PDO SQLite enabled and a web server with the document root set to this directory:

```sh
php -S 127.0.0.1:8000
```

Open <http://127.0.0.1:8000>. The app creates `data/scoreboard.sqlite` automatically. To use a different location, set `DATA_DIR` before starting PHP.

## What it does

- One live quiz room per shared room link; create a new room for each quiz.
- Host starts the timer when everyone is ready; time is measured by the server, not participant device clocks.
- The leaderboard refreshes automatically and sorts the first 100 submissions by elapsed time.
- Any answer is accepted. This app measures speed, not correctness.
- No accounts or personal data beyond the participant/team name and answer. Anyone with a room code can start or submit, so share it with your workshop group.

## SQLite backup

Download or back up `/var/data/scoreboard.sqlite` from the Render persistent disk regularly if you need to keep quiz history. Deleting the Render disk permanently deletes the rooms and submissions stored on it.

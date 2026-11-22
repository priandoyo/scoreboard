# Scoreboard

A small workshop quiz app: a host creates a question and shares a room code; participants submit a name and answer from their own devices. The leaderboard ranks submissions by elapsed time from when the host starts the clock. **Answers are not graded** — speed alone determines the order.

## Run and deploy

The web interface is static HTML/CSS/JavaScript, and the JSON API is PHP. The API uses the community PHP runtime for Vercel and Supabase for shared, persistent data. A database is required so participants on different devices see the same room and live leaderboard.

1. Create a Supabase project.
2. In its SQL Editor, run the schema below.
3. In Vercel, import this repository and add `SUPABASE_URL` and `SUPABASE_SERVICE_ROLE_KEY` as environment variables for the deployment. Find the project URL and service-role key in Supabase project settings under **API**. Keep the service-role key private; never put it in browser code or commit it to the repository.
4. Deploy. Open the Vercel URL, choose **Host a quiz**, and share the room code or link with participants.

```sql
create table public.quiz_rooms (
  code text primary key check (code ~ '^[A-Z0-9]{5}$'),
  prompt text not null check (char_length(prompt) between 1 and 240),
  created_at timestamptz not null default now(),
  started_at timestamptz
);

create table public.quiz_submissions (
  id uuid primary key default gen_random_uuid(),
  room_code text not null references public.quiz_rooms(code) on delete cascade,
  participant_name text not null check (char_length(participant_name) between 1 and 40),
  answer text not null check (char_length(answer) between 1 and 160),
  elapsed_ms integer not null check (elapsed_ms >= 0),
  submitted_at timestamptz not null default now()
);

create index quiz_submissions_leaderboard_idx
  on public.quiz_submissions (room_code, elapsed_ms, submitted_at);

alter table public.quiz_rooms enable row level security;
alter table public.quiz_submissions enable row level security;
```

The API uses the Supabase service-role key server-side, which bypasses row-level security. No database policies for browser access are needed. Do not expose this key publicly.

## Notes

- The leaderboard refreshes every 2.5 seconds and shows the first 100 submissions, fastest first.
- The server records the start time and submission time, so participants do not need synchronized device clocks.
- This starter does not include host accounts or answer verification. Anyone with a room link can submit; anyone who knows a room code can currently start it. Use it for trusted workshop groups, and add authentication/rate limiting before using it for public events.
- Room data is retained in Supabase until you delete it. Apply your own cleanup/retention policy if needed.

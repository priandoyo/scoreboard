# Scoreboard

A cheerful, lightweight quiz scoreboard for workshop groups. A host creates a question, shares a room code or link, and participants submit their name and answer. The board ranks them by how quickly they submitted — answers are not graded.

## Project Timeline

| Date | Milestone |
|---|---|
| 22 November 2026 | Project deployed to Render using a Blueprint. |
| 2 December 2026 | Render service deleted after identifying charges from the paid Starter instance and persistent disk. |

The GitHub repository and source code remain available. Only the Render deployment was removed.

## Technology

- **Backend:** PHP 8.3
- **Web Server:** Apache
- **Containerization:** Docker
- **Database:** SQLite with PDO SQLite
- **Frontend:** HTML, CSS, JavaScript
- **Deployment:** Render Blueprint

## Features

- One live quiz room per shared room link.
- Create questions and share room codes with participants.
- Server-side timer to measure submission speed.
- Automatic leaderboard updates.
- Ranking based on submission time.
- No user registration required.

## Run Locally

Requires PHP 8.3+ with PDO SQLite enabled.

```bash
php -S 127.0.0.1:8000
```

Open http://127.0.0.1:8000.

The application automatically creates `data/scoreboard.sqlite`.

## Previous Render Deployment

The application was initially deployed to Render on **22 November 2026**.

The original `render.yaml` configuration was:

```yaml
services:
  - type: web
    name: scoreboard
    runtime: docker
    plan: starter
    region: singapore
    healthCheckPath: /index.php?action=health
    disk:
      name: scoreboard-data
      mountPath: /var/data
      sizeGB: 1
    envVars:
      - key: DATA_DIR
        value: /var/data
```

### Why Was I Charged?

The deployment configuration contained two billable resources:

1. **Starter Web Service:** `plan: starter` selected a paid compute instance.
2. **Persistent Disk:** The 1 GB disk mounted at `/var/data` was also billable.

The SQLite database was stored on the persistent disk, allowing data to survive deployments and restarts.

### Render Payment – November 2026

The November invoice showed a total charge of **USD 2.05**.

| Description | Amount |
|---|---:|
| Server usage | $1.98 |
| Disk storage | $0.07 |
| **Total** | **$2.05** |

![Render payment invoice](payment.png)

On **2 December 2026**, the Render service was deleted after identifying the paid infrastructure configuration.

## Lessons Learned

1. **Always inspect deployment configuration.** A `render.yaml` file can explicitly select paid infrastructure. Never assume that a deployment automatically uses the free tier.

2. **Compute and storage have separate costs.** A free application runtime does not necessarily mean attached persistent storage is free.

3. **Check instance types before deployment.** The `plan: starter` setting explicitly selected a paid service.

4. **Monitor cloud expenditure.** Check the billing dashboard and individual resource usage after deployment.

5. **Understand spending limits.** Build Pipeline spending limits do not necessarily cover runtime compute and persistent disk charges.

6. **Separate source code from infrastructure.** Deleting a cloud deployment does not require deleting the GitHub repository. Source code can remain available for future deployment elsewhere.

**Key takeaway:** Before deploying any application to the cloud, review every infrastructure component — compute, storage, database, networking, and managed services — and understand its pricing.

## SQLite Backup

For deployments using persistent storage, regularly back up `/var/data/scoreboard.sqlite` if quiz history needs to be retained.

Deleting the persistent disk permanently deletes the rooms and submissions stored on it.

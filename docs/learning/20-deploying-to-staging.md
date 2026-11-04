# Lesson 20 — Deploying to staging, on free tiers (M7, part 1)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**Putting client files "in the cloud" is allowed, with care.** A lawyer may store client information with an outside company (a server host, a database service, a file store). The Massachusetts Bar's ethics committee said so back in 2012 (Opinion 12-03, about online document storage). The condition: the lawyer makes **reasonable efforts** to check that the provider keeps the data confidential and secure. That's Rule 1.6(c) again, plus Rule 5.3, which makes lawyers responsible for the outside help they use. In practice that means:
- knowing **who** holds the data and **where** (we pick US regions everywhere: PRD §10);
- encryption, backups, and the ability to get the data **back out** (M7's export and restore test);
- reading the provider's terms on confidentiality before **real** client data goes in.

**So staging holds no real client data.** This deployment is a full copy of the app on the internet, but only for us, with the **fictional demo firm**. Real clients wait until M7's security review, backup-restore test and a look at each provider's terms. Free plans in particular come with fewer promises (no uptime guarantee, no support).

---

## The map
```
 browser ──https──▶ Vercel (Next.js frontend)
                      │  /backend/* is passed through (the rewrite in next.config.ts)
                      ▼
                    Render (Laravel backend, a Docker container) ──▶ Neon (Postgres database)
                      │                                         └──▶ Cloudflare R2 (Documents)
                      ▲
 GitHub Actions ──────┘  every 15 min: POST /api/cron/run (wakes it, runs Gmail sync + reminders)
```

| Piece | Service (free tier) | The catch on the free plan |
|---|---|---|
| Frontend | Vercel Hobby | For non-commercial use; move to Pro before selling. |
| Backend | Render Free web service | Sleeps after 15 idle minutes; the first visit after that waits ~1 minute. No background workers. |
| Database | Neon Free | Small (0.5 GB), and also naps when idle (wakes in about a second). |
| Files | Cloudflare R2 | 10 GB free. Cloudflare may ask for a card to switch R2 on. |
| Timer | GitHub Actions schedule | Runs can start a few minutes late. |

## Step by step

Do these in order. Each step tells you what to **write down** for later. Keep those notes in a password manager or another private place, never in git or the chat.

### 1. Neon: the database
1. Sign up at **neon.com** (GitHub login is fine). Create a project: name `alison-burgess-staging`, Postgres **17** (same as local), region **AWS US East (N. Virginia)**.
2. On the project dashboard click **Connect**. Turn **Connection pooling off**, so you get the *direct* address.
3. Copy the connection string. It looks like `postgresql://neondb_owner:…@ep-….us-east-1.aws.neon.tech/neondb?sslmode=require`.
   📝 **DB_URL** (secret: it contains the password)

### 2. Cloudflare R2: the documents bucket
1. Sign up at **cloudflare.com**. In the dashboard: **R2 Object Storage**. Accept the free plan; it may ask for a card even though you'll stay inside the free 10 GB.
2. **Create bucket**: name `alison-burgess-staging-documents`, location **Automatic** (or the hint *Eastern North America*). Leave public access **off**.
3. **R2 → Manage API tokens → Create API token** (an *Account* token):
   - permission **Object Read & Write**, applied to **that bucket only**;
   - create it, then copy the three values it shows **once**:
   📝 **Access Key ID**, 📝 **Secret Access Key** (secret), 📝 the **S3 endpoint**: `https://<account-id>.r2.cloudflarestorage.com`

### 3. Make two secrets on your laptop
In a terminal, in the M6 workspace's `backend` folder:
```bash
php artisan key:generate --show
```
📝 **APP_KEY** (starts with `base64:`). This is the key that encrypts the Gmail tokens and sessions. A new one for staging, never your local one.
```bash
openssl rand -hex 32
```
📝 **CRON_SECRET** (the password the timer uses).

### 4. Render: the backend
1. Sign up at **render.com** with GitHub, and allow it to see the `alison-burgess` repository.
2. **New → Web Service →** pick the repo.
   - Name: `alison-burgess-api` (your address becomes `https://alison-burgess-api.onrender.com`, or similar if taken). 📝 **API URL**
   - Region **Virginia (US East)**. Branch `main`. **Root Directory: `backend`**. Language/Runtime **Docker** (it finds `backend/Dockerfile`).
   - Instance type **Free**.
   - Advanced → **Health Check Path: `/up`**.
3. **Environment variables**: add each row below. For `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS`, guess the Vercel address for now (`https://alison-burgess.vercel.app`). You'll correct them in step 6.

| Key | Value |
|---|---|
| `APP_NAME` | `Alison Burgess` |
| `APP_ENV` | `staging` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | 📝 from step 3 |
| `APP_URL` | 📝 API URL |
| `FRONTEND_URL` | `https://alison-burgess.vercel.app` (fix in step 6) |
| `SANCTUM_STATEFUL_DOMAINS` | `alison-burgess.vercel.app` (no `https://`; fix in step 6) |
| `SESSION_SECURE_COOKIE` | `true` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `info` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | 📝 from Neon |
| `DOCUMENTS_DRIVER` | `s3` |
| `AWS_ACCESS_KEY_ID` | 📝 from R2 |
| `AWS_SECRET_ACCESS_KEY` | 📝 from R2 |
| `AWS_DEFAULT_REGION` | `auto` |
| `AWS_ENDPOINT` | 📝 R2 endpoint |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `true` |
| `AWS_SERVER_SIDE_ENCRYPTION` | `none` (R2 encrypts by itself) |
| `DOCUMENTS_BUCKET` | `alison-burgess-staging-documents` |
| `GMAIL_DRIVER` | `fake` (the demo mailbox; real Gmail in step 8) |
| `CRON_SECRET` | 📝 from step 3 |
| `SEED_DEMO_DATA` | `true` |

4. **Create Web Service**. Watch the **Logs** tab: it builds the image (several minutes the first time), runs the migrations, adds the demo firm, then shows the service as **Live**. Open `📝 API URL/api/health`: you should see `{"status":"ok","database":"ok"}`.

### 5. Vercel: the frontend
1. Sign up at **vercel.com** with GitHub. **Add New → Project →** import `alison-burgess`.
2. **Root Directory: `frontend`** (click *Edit*). Framework: Next.js (detected).
3. **Environment Variables**:
   - `BACKEND_URL` = 📝 API URL (no slash at the end)
   - `FRONTEND_URL` = `https://<project-name>.vercel.app` (the project name you see on this page)
4. **Deploy**. When it's done, Vercel shows your address. 📝 **Site URL**

### 6. Point them at each other
If the Site URL isn't exactly what you guessed in step 4:
- Render → your service → **Environment**: fix `FRONTEND_URL` (with `https://`) and `SANCTUM_STATEFUL_DOMAINS` (host only). Save; Render redeploys.
- Vercel → Project → Settings → Environment Variables: check `FRONTEND_URL`, then **Deployments → ⋯ → Redeploy** (environment variables are read when the site is built).

### 7. GitHub: the 15-minute timer
GitHub → the repo → **Settings → Secrets and variables → Actions → New repository secret**, twice:
- `STAGING_API_URL` = 📝 API URL
- `CRON_SECRET` = 📝 the same CRON_SECRET as on Render

Then **Actions → Staging cron → Run workflow** to try it by hand. A green check means the backend woke up and ran its work.

### 8. Later: real Gmail on staging
In the Google console: your OAuth client → **Authorized redirect URIs → Add URI** → `📝 Site URL/backend/gmail/callback`. On Render set `GMAIL_DRIVER=google`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and `GOOGLE_REDIRECT_URI` (that same address).

### 9. Our own address: `alison-burgess.mekiki.tech`
The domain `mekiki.tech` is registered at get.tech, and its DNS is served by get.tech's name servers (`*.orderbox-dns.com`).
1. **Vercel**: `alison-burgess.mekiki.tech` is already added to the project (Settings → Domains).
2. **get.tech → Manage DNS → Add CNAME record**:

   | Type | Host / Name | Value / Points to | TTL |
   |---|---|---|---|
   | CNAME | `alison-burgess` | `cname.vercel-dns.com` | 3600 (or the lowest offered) |

   Only type the part before `.mekiki.tech` in the Host box. Vercel also lists a project-specific target (`3d84cb7bbfd7dd21.vercel-dns-017.com`); either one works.
3. Wait for Vercel → Settings → Domains to show **Valid Configuration** (minutes to a few hours). Vercel then issues the HTTPS certificate by itself.
4. **Render → Environment**: set `SANCTUM_STATEFUL_DOMAINS` = `alison-burgess.vercel.app,alison-burgess.mekiki.tech` (both, comma-separated, no `https://`). Save.
5. Once the new address works: set `FRONTEND_URL` = `https://alison-burgess.mekiki.tech` on **both** Render and Vercel, then redeploy on Vercel. If real Gmail is on, add `https://alison-burgess.mekiki.tech/backend/gmail/callback` in the Google console and update `GOOGLE_REDIRECT_URI`.

**Concept: a CNAME is a nickname.** It tells the internet "`alison-burgess.mekiki.tech` is really `cname.vercel-dns.com`, so ask over there." Vercel can then move its servers around without you editing DNS again. A subdomain like this uses a CNAME. The bare `mekiki.tech` can't, so it would use an **A record** (a fixed IP address) instead.

### Try it
Open the 📝 Site URL. The first visit can take a minute while Render wakes up. Log in as `lawyer@demo.test` / `demo-password-123`, open a matter, upload a small PDF (it goes to R2), and download it again.

## Concepts

### A container: the app plus everything it needs, in one box
`backend/Dockerfile` is a recipe. Start from an image that already has PHP 8.5, nginx and the right extensions; add our Composer packages; add our code. Render follows the recipe and runs the result. The same recipe builds the same box on any host, which is why "works on my machine" problems mostly disappear. We start from `serversideup/php`, an image made for Laravel. Its start-up scripts cache the config and **run the migrations** each time the container starts, so a deploy that adds a table just works.

### Settings live in the environment, not in the code
The same code runs on your laptop and on Render. Only the **environment variables** differ: the database address, the bucket, the keys. Locally they come from `.env`. On Render and Vercel you type them into the dashboard. That's how one codebase serves many environments, and how secrets stay out of git (the "12-factor app" idea).

### Free plans sleep, so a timer wakes them
A free Render server stops after 15 quiet minutes, and nothing runs while it's stopped. That includes the scheduler that does the Gmail sync. So `POST /api/cron/run` does the scheduled work *when called*, and a free GitHub Actions schedule calls it every 15 minutes. The secret header makes sure only our timer can trigger it, and `hash_equals` compares it in constant time. Each command it runs is **idempotent** (safe to repeat), so late or doubled runs do no harm.

### Proxies, and why Laravel must trust them
Every request now passes through two middlemen: Vercel's rewrite, then Render's load balancer. Each one adds `X-Forwarded-For` (who the visitor really is) and `X-Forwarded-Proto` (`https`). `trustProxies(at: '*')` tells Laravel to believe those headers. Without it, Laravel would think every visitor is "the proxy" (so one person's failed logins would lock *everyone* out of login), and it would think the site is plain `http`.

### Why cookies still work across two hosts
The browser only ever talks to `…vercel.app`. The `/backend/*` rewrite forwards API calls to Render behind the scenes, so the login cookie belongs to the Vercel address and counts as **first-party**. No CORS setup is needed (lesson 01's design pays off here). `SESSION_SECURE_COOKIE=true` makes the browser send that cookie only over HTTPS.

## 🔦 Syntax spotlight: `env()` vs `config()`
**What they are:** `env('KEY', 'default')` reads an environment variable. `config('file.key')` reads a value from a file in `config/`.

```php
// config/services.php: env() lives here, and only here
'cron' => [
    'secret' => env('CRON_SECRET', ''),
],

// app/Http/Controllers/CronController.php: the code asks config()
$secret = (string) config('services.cron.secret');
```

**The rule:** call `env()` **only inside `config/` files**. Everywhere else, use `config()`.

**Why:** on start-up, the container runs `php artisan config:cache`. That reads every config file once and saves the result as one fast PHP file. After that, Laravel doesn't load `.env` at all. Any `env()` call in a controller would then quietly return its default: an empty secret, a missing key. It works on your laptop (no cache) and breaks in production, the worst kind of bug. `config()` reads the cached values, so it works everywhere.

**Defaults:** the second argument is used when the variable isn't set (`env('GMAIL_DRIVER', 'google')`). Pick a default that's **safe**: our cron secret defaults to `''`, which switches the endpoint off rather than leaving it open.

**Relatives:** `config(['services.cron.secret' => 'x'])` *sets* a value (our tests do this), and `php artisan config:show services.gmail` prints what Laravel actually sees.

## Known risks to check on staging
- **Big uploads through Vercel.** Vercel limits request bodies on some paths (around 4.5 MB). Our `/backend` rewrite *may* hit that limit for large documents. Upload a 10 MB PDF on staging and see what happens. If it fails, the fix is to send uploads straight to Render or R2.
- **Cold starts.** The first request after a nap waits for Render to wake (about a minute). If Vercel gives up first, refresh once. Another reason the free plan is for staging only.

## Interview questions
- *What's the difference between staging and production?* Same code and setup, different data and audience: staging is for testing deploys and features with fake data, production serves real users.
- *Why containers?* A reproducible package of the app and its runtime: the same image runs locally, in CI and on any host.
- *Why not call `env()` outside config files?* After `config:cache`, `.env` isn't loaded, so those calls return defaults. Read settings through `config()`.
- *What's a reverse proxy, and what does "trusting" it mean?* A server in front of yours that forwards requests. Trusting it means believing the `X-Forwarded-*` headers it sets about the client's IP and protocol, and trusting only proxies you control.
- *How do you run scheduled jobs on a host that sleeps?* An external scheduler calls a protected endpoint, and the jobs are idempotent so retries and late runs are harmless.

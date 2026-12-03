# Team Chat API (Laravel + MongoDB)

A Slack-style team chat backend with workspaces, teams, public and private channels, direct channels and real-time messaging.

> The code and payloads below are starter samples. Edit them to fit your project and test them before use.

## Contents

1. [Features](#features)
2. [Tech Stack](#tech-stack)
3. [Installation](#installation)
4. [Structure and Permissions](#structure-and-permissions)
5. [Database Design](#database-design)
6. [API Endpoints](#api-endpoints)
7. [Sample Requests](#sample-requests)
8. [Sample Code](#sample-code)
9. [Real-time Events](#real-time-events)
10. [Testing, Deployment and Roadmap](#testing)

## Features

- Register, login and logout with API tokens
- Create workspaces and invite members by email
- Teams inside a workspace
- Public and private channels inside a team
- Direct channels (one-to-one or group) inside a workspace
- Text, voice, file and attachment messages
- Polls, GIFs and stickers
- Real-time delivery over WebSockets

## Tech Stack

| Layer | Choice |
|---|---|
| Framework | Laravel 12 (12.51+) or 13 |
| Language | PHP 8.2+ (Laravel 13 needs 8.3+) |
| Database | MongoDB via `mongodb/laravel-mongodb` |
| Auth | Laravel Sanctum |
| Real-time | Laravel Reverb |
| Files | Local private disk or S3 |
| GIFs | GIPHY API |

## Installation

### Requirements

- PHP with the `mongodb` extension (`pecl install mongodb`)
- Composer
- MongoDB server or MongoDB Atlas
- Node.js, if you build a web client

Start MongoDB locally with Docker:

```bash
docker run -d --name chat-mongo -p 27017:27017 mongo:8
```

### Create the project

```bash
composer create-project laravel/laravel team-chat
cd team-chat
composer require mongodb/laravel-mongodb
php artisan install:api            # Sanctum
php artisan install:broadcasting   # choose Reverb
```

### Environment (`.env`)

```env
APP_URL=http://localhost:8000

DB_CONNECTION=mongodb
DB_URI=mongodb://127.0.0.1:27017
DB_DATABASE=team_chat

SESSION_DRIVER=file
CACHE_STORE=file
# sync is for local development; use Redis in production
QUEUE_CONNECTION=sync

BROADCAST_CONNECTION=reverb
FILESYSTEM_DISK=local
MAIL_MAILER=log

GIPHY_API_KEY=your_key_here
```

Keep the `REVERB_*` values that the installer added.

### Config

`config/database.php`, inside `connections`:

```php
'mongodb' => [
    'driver'   => 'mongodb',
    'dsn'      => env('DB_URI', 'mongodb://127.0.0.1:27017'),
    'database' => env('DB_DATABASE', 'team_chat'),
],
```

`config/services.php`:

```php
'giphy' => ['key' => env('GIPHY_API_KEY')],
```

`bootstrap/app.php`: let token clients authorize private WebSocket channels. Replace the `channels:` line in `withRouting()` (if present) with this call on the application builder:

```php
->withBroadcasting(
    __DIR__.'/../routes/channels.php',
    ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
)
```

### Run

After adding the models and migration from [Sample Code](#sample-code):

```bash
php artisan migrate
php artisan serve
php artisan reverb:start   # in a second terminal
```

## Structure and Permissions

```
User
└── Workspace
    ├── Members (owner | admin | member)
    ├── Invitations
    ├── Teams
    │   └── Channels (public | private)
    │       └── Messages
    └── Direct Channels (1:1 or group)
        └── Messages
```

| Action | Owner | Admin | Member |
|---|:-:|:-:|:-:|
| Delete workspace | ✅ | ❌ | ❌ |
| Invite or remove members | ✅ | ✅ | ❌ |
| Create team | ✅ | ✅ | ❌ |
| Create channel in own team | ✅ | ✅ | ✅ |
| Start a direct channel | ✅ | ✅ | ✅ |

Access rules:

- **Public channel:** any member of the team can read and post.
- **Private channel:** only channel members can read and post.
- **Direct channel:** only its participants, including when the user is an admin or owner.
- Every request also requires current workspace membership.

## Database Design

| Collection | Main fields |
|---|---|
| `users` | name, email, password, avatar |
| `workspaces` | name, slug, owner_id |
| `workspace_members` | workspace_id, user_id, role |
| `invitations` | workspace_id, email, role, token_hash, invited_by, expires_at, accepted_at |
| `teams` | workspace_id, name, member_ids[] |
| `channels` | workspace_id, team_id, name, type, member_ids[], dm_key |
| `messages` | channel_id, user_id, type, body, attachments[], poll, gif, sticker_id |
| `poll_votes` | message_id, user_id, option_key |
| `stickers` | pack, name, path |

Message `type` values: `text`, `voice`, `file`, `attachment`, `poll`, `gif`, `sticker`.

`file` is a single document. `attachment` is one or more files sent with an optional caption.

Example message document:

```json
{
  "_id": "6750a1f2c3d4e5f607182930",
  "channel_id": "6750a0b1c3d4e5f607182911",
  "user_id": "67509f00c3d4e5f607182901",
  "type": "voice",
  "body": null,
  "attachments": [
    { "path": "chat/abc.webm", "name": "voice.webm", "mime": "audio/webm", "size": 48211, "duration": 12 }
  ],
  "created_at": "2026-12-03T07:36:00Z"
}
```

## API Endpoints

Base URL: `/api/v1`. All routes except register and login need `Authorization: Bearer {token}`. Send `Accept: application/json` on every request.

✅ = sample code included below. ✏️ = planned, write it yourself.

| Method | Endpoint | Description | Code |
|---|---|---|:-:|
| POST | `/auth/register` | Register | ✅ |
| POST | `/auth/login` | Login | ✅ |
| POST | `/auth/logout` | Logout | ✅ |
| GET | `/auth/me` | Current user | ✅ |
| GET, POST | `/workspaces` | List or create workspaces | ✅ |
| PATCH, DELETE | `/workspaces/{workspace}` | Update or delete | ✏️ |
| GET | `/workspaces/{workspace}/members` | List members | ✏️ |
| DELETE | `/workspaces/{workspace}/members/{user}` | Remove member | ✏️ |
| POST | `/workspaces/{workspace}/invitations` | Invite by email | ✅ |
| POST | `/invitations/accept` | Accept invite | ✅ |
| POST | `/workspaces/{workspace}/teams` | Create team | ✅ |
| GET | `/workspaces/{workspace}/teams` | List teams | ✏️ |
| POST | `/workspaces/{workspace}/teams/{team}/members` | Add team member | ✅ |
| GET, POST | `/workspaces/{workspace}/teams/{team}/channels` | List or create channels | ✅ |
| POST | `/channels/{channel}/members` | Add to private channel | ✅ |
| DELETE | `/channels/{channel}/members/{user}` | Remove from channel | ✏️ |
| GET, POST | `/workspaces/{workspace}/direct-channels` | List or open direct channels | ✅ |
| GET, POST | `/channels/{channel}/messages` | History or send | ✅ |
| PATCH, DELETE | `/messages/{message}` | Edit or delete own message | ✏️ |
| GET | `/messages/{message}/attachments/{index}` | Download a file | ✅ |
| POST | `/messages/{message}/vote` | Vote on a poll | ✅ |
| GET | `/gifs/search?q=` | Search GIFs | ✅ |
| GET | `/stickers` | List stickers | ✅ |

## Sample Requests

**Register**

```http
POST /api/v1/auth/register

{ "name": "Ali", "email": "ali@example.com", "password": "secret123", "password_confirmation": "secret123" }
```

```json
{ "user": { "id": "...", "name": "Ali", "email": "ali@example.com" }, "token": "..." }
```

**Create workspace, invite, accept**

```http
POST /api/v1/workspaces
{ "name": "Acme" }

POST /api/v1/workspaces/{workspace}/invitations
{ "email": "sara@example.com", "role": "member" }

POST /api/v1/invitations/accept
{ "token": "token-from-email" }
```

**Create team and channel**

```http
POST /api/v1/workspaces/{workspace}/teams
{ "name": "Engineering" }

POST /api/v1/workspaces/{workspace}/teams/{team}/channels
{ "name": "backend", "type": "private" }
```

**Open a direct channel**

```http
POST /api/v1/workspaces/{workspace}/direct-channels
{ "user_ids": ["<other-user-id>"] }
```

**Send messages** (`POST /api/v1/channels/{channel}/messages`)

```json
{ "type": "text", "body": "Hello team" }
```

```json
{ "type": "poll", "poll": { "question": "Lunch?", "options": ["Biryani", "Pizza"], "multiple": false } }
```

```json
{ "type": "gif", "gif": { "id": "abc123", "url": "https://media.giphy.com/media/abc123/giphy.gif" } }
```

```json
{ "type": "sticker", "sticker_id": "<sticker-id>" }
```

Voice and files use `multipart/form-data`:

```bash
curl -X POST http://localhost:8000/api/v1/channels/$CHANNEL/messages \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F type=voice -F duration=12 -F "files[]=@voice.webm"

curl -X POST http://localhost:8000/api/v1/channels/$CHANNEL/messages \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F type=attachment -F body="Design files" \
  -F "files[]=@mockup.png" -F "files[]=@spec.pdf"
```

**Vote**




## Testing

```bash
php artisan test
```

Use a separate database (for example `DB_DATABASE=team_chat_test` in `phpunit.xml`). Cover at least:

- A non-member cannot read a private or direct channel
- A removed workspace member loses access
- An invitation cannot be reused or accepted after expiry
- A single-choice poll rejects two options

## Deployment

- Use MongoDB Atlas or a replica set with backups
- Set `APP_DEBUG=false` and serve over HTTPS and WSS
- Set `QUEUE_CONNECTION=redis` and run `php artisan queue:work`
- Keep Reverb and queue workers running with Supervisor
- Store files on S3 and scan uploads for malware
- Set PHP `upload_max_filesize` and `post_max_size` above your upload limits

## Roadmap

- [ ] Message edit, delete, reactions and threads
- [ ] Message search

## License

MIT

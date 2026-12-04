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
7. [Testing, Deployment and Roadmap](#testing)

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
| Auth | Manual Bearer Token |

| Files | Local  disk  |


## Installation

### Requirements

- PHP with the `mongodb` extension (`pecl install mongodb`)
- Composer
- MongoDB server or MongoDB Atlas




### Create the project

```bash
composer create-project laravel/laravel team-chat
cd team-chat
composer require mongodb/laravel-mongodb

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
QUEUE_CONNECTION=mongodbdatabase

BROADCAST_CONNECTION=reverb
FILESYSTEM_DISK=local
MAIL_MAILER=log


```


### Config

`config/database.php`, inside `connections`:

```php
'mongodb' => [
    'driver'   => 'mongodb',
    'dsn'      => env('DB_URI', 'mongodb://127.0.0.1:27017'),
    'database' => env('DB_DATABASE', 'team_chat'),
],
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
| `users` | name, email, email_verified_at,password, avatar,status_mode,job_responsibilities |
| `users_token` | user_id, token_hash, expires_at |
| `companies/workspaces` | name, creator_id, user_ids |
| `invitations` | company_id,token, user_id, expires_at, invitation |
| `teams` | company_id, creator_id,name, description,user_ids[] |
| `channels` | company_id, creator_id,name,type ,description,direct_key, message_permission,allowed_sender_ids |
| `channel_members` | channel_id, added_by,joined_by,joined_date ,is_recent |
| `messages` | 'channel_id',user_id,parent_id,body,attachments,embeds,mentions,is_important,is_forwarded,forwarded_from_message_id,forwarded_by,recipient_user_ids,
edited_at,deleted_at,poll_id,is_code, |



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

Base URL: `/api/v1` with all routes. All routes except register and login need `Authorization: Bearer {token}`. Send `Accept: application/json` on every request.Below are just some main endpoints.

✅ = sample code included below. ✏️ = planned, write it yourself.

| Method | Endpoint | Description | Code |
|---|---|---|:-:|
| POST | `/auth/register` | Register | ✅ |
| POST | `/auth/login` | Login | ✅ |
| POST | `/auth/logout` | Logout | ✅ |
| GET | `/auth/me` | Current user | ✅ |
| `workspace/company` will be created at registration  |
| GET | `/company/{company}/members` | List members | ✏️ |
| POST | `/sendinvitation` | Invite by email | ✅ |
| POST | `/invitation/register/{token}` | Accept invite | ✅ |
| POST | `/invitation/login/{token}` | Accept invite | ✅ |
| POST | `/{company}/teams` | Create team | ✅ |
| GET | `/{company}/teams` | List teams | ✅ |
| PUT,DELETE | `/{company}/teams/{team}` | Edit,Delete teams | ✏️ |
| POST | `/{company}/teams/{team}/multiplemembers` | Add team members | ✅ |
| GET | `/{company}/teams/{team}/members` | List Team members | ✏️ |
| DELETE | `/{company}/teams/{team}/members/{targetuser}` | Remove Team member | ✏️ |
| GET, POST | `/{company}/teams/{team}/channels` | List or create channels | ✅ |
| PATCH,DELETE | `/{company}/teams/{team}/channels/{channel}` | Edit,Delete Channels | ✏️ |
| POST | `/{company}/teams/{team}/channels/{channel}/members` | Add to  channel | ✅ |
| GET | `/{company}/teams/{team}/channels/{channel}/members` | List Channel members | ✏️ |
| DELETE | `/{company}/teams/{team}/channels/{channel}/members/{targetUser}` | Remove from channel | ✏️ |
| GET, POST | `/{company}/direct-channels` | List or open direct channels | ✅ |
| GET, POST | `/{company}/teams/{team}/channels/{channel}/messages` | History or send | ✅ |
| PATCH, DELETE | `/{company}/teams/{team}/channels/{channel}/messages/{message}` | Edit or delete own message | ✏️ |
| GET | `/{company}/teams/{team}/channels/{channel}/messages/{message}/attachments/{attachment}` | Download/Show a file | ✅ |
| POST | `/{company}/teams/{team}/channels/{channel}/messages/{message}/reactions` | Reactions | ✅ |
| GET, POST | `/{company}/direct-channels/{channel}/messages` | History or send dms | ✅ |
| PATCH, DELETE | `/{company}/direct-channels/{channel}/messages/{message}` | Edit or delete own dm message | ✏️ |
| GET | `/{company}/direct-channels/{channel}/messages/{message}/attachments/{attachment}` | Download/Show a file | ✅ |
| POST | `/{company}/direct-channels/{channel}/messages/{message}/reactions` | Reactions dms | ✅ |
| POST | `/poll/answer` | Vote on a poll | ✅ |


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
- Set `QUEUE_CONNECTION=mongodbdatabase` and run `php artisan queue:work `
- Keep Reverb and queue workers running with Supervisor
- Store files on S3 and scan uploads for malware
- Set PHP `upload_max_filesize` and `post_max_size` above your upload limits

## Roadmap

- [ ] Message edit, delete, reactions and threads
- [ ] Message search

## License

MIT

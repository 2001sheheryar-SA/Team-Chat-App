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

```http
POST /api/v1/messages/{message}/vote
{ "option_keys": ["o0"] }
```

## Sample Code

### Folder layout

```
app/
├── Events/MessageSent.php
├── Http/Controllers/Api/
│   ├── AuthController.php
│   ├── WorkspaceController.php
│   ├── TeamController.php
│   ├── ChannelController.php
│   ├── MessageController.php
│   └── MediaController.php
└── Models/
database/migrations/
routes/api.php
routes/channels.php
```

### Models

`app/Models/User.php`

```php
<?php

namespace App\Models;

use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use MongoDB\Laravel\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $connection = 'mongodb';
    protected $fillable = ['name', 'email', 'password', 'avatar'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
```

`app/Models/PersonalAccessToken.php`

```php
<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;
use MongoDB\Laravel\Eloquent\DocumentModel;

class PersonalAccessToken extends SanctumToken
{
    use DocumentModel;

    protected $connection = 'mongodb';
    protected $table = 'personal_access_tokens';
    protected $keyType = 'string';
}
```

In `app/Providers/AppServiceProvider.php`:

```php
public function boot(): void
{
    \Laravel\Sanctum\Sanctum::usePersonalAccessTokenModel(\App\Models\PersonalAccessToken::class);
}
```

`app/Models/Workspace.php`

```php
<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Workspace extends Model
{
    protected $fillable = ['name', 'slug', 'owner_id'];

    public function roleOf(User $user): ?string
    {
        return WorkspaceMember::where('workspace_id', $this->id)
            ->where('user_id', $user->id)
            ->first()?->role;
    }
}
```

`app/Models/Channel.php`

```php
<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Channel extends Model
{
    protected $fillable = ['workspace_id', 'team_id', 'name', 'type', 'member_ids', 'dm_key'];

    public function canAccess(User $user): bool
    {
        $workspace = Workspace::find($this->workspace_id);

        if (! $workspace?->roleOf($user)) {
            return false;
        }

        if ($this->type === 'public') {
            $team = Team::find($this->team_id);

            return in_array($user->id, $team?->member_ids ?? [], true);
        }

        return in_array($user->id, $this->member_ids ?? [], true);
    }
}
```

The other models only need `$fillable`. Put each class in its own file:

```php
<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class WorkspaceMember extends Model
{
    protected $table = 'workspace_members';
    protected $fillable = ['workspace_id', 'user_id', 'role'];
}

// Team.php
class Team extends Model
{
    protected $fillable = ['workspace_id', 'name', 'member_ids'];
}

// Invitation.php
class Invitation extends Model
{
    protected $fillable = ['workspace_id', 'email', 'role', 'token_hash', 'invited_by', 'expires_at', 'accepted_at'];
    protected $casts = ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
}

// Message.php
class Message extends Model
{
    protected $fillable = ['channel_id', 'user_id', 'type', 'body', 'attachments', 'poll', 'gif', 'sticker_id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Keep storage paths out of API responses
    public function toArray(): array
    {
        $data = parent::toArray();

        if (isset($data['attachments'])) {
            $data['attachments'] = array_map(
                fn (array $file) => \Illuminate\Support\Arr::except($file, 'path'),
                $data['attachments'],
            );
        }

        return $data;
    }
}

// PollVote.php
class PollVote extends Model
{
    protected $table = 'poll_votes';
    protected $fillable = ['message_id', 'user_id', 'option_key'];
}

// Sticker.php
class Sticker extends Model
{
    protected $fillable = ['pack', 'name', 'path'];
}
```

### Indexes migration

`database/migrations/2026_12_03_000000_create_chat_indexes.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', fn (Blueprint $c) => $c->unique('slug'));
        Schema::create('workspace_members', fn (Blueprint $c) => $c->unique(['workspace_id', 'user_id']));
        Schema::create('invitations', fn (Blueprint $c) => $c->unique('token_hash'));
        Schema::create('teams', fn (Blueprint $c) => $c->index('workspace_id'));
        Schema::create('channels', function (Blueprint $c) {
            $c->index(['workspace_id', 'team_id']);
            $c->unique('dm_key', null, null, ['sparse' => true]);
        });
        Schema::create('messages', fn (Blueprint $c) => $c->index(['channel_id' => 1, '_id' => -1]));
        Schema::create('poll_votes', fn (Blueprint $c) => $c->unique(['message_id', 'user_id', 'option_key']));
    }

    public function down(): void
    {
        foreach (['workspaces', 'workspace_members', 'invitations', 'teams', 'channels', 'messages', 'poll_votes'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
```

### Routes (`routes/api.php`)

```php
<?php

use App\Http\Controllers\Api\{AuthController, ChannelController, MediaController, MessageController, TeamController, WorkspaceController};
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);

        Route::get('workspaces', [WorkspaceController::class, 'index']);
        Route::post('workspaces', [WorkspaceController::class, 'store']);
        Route::post('workspaces/{workspace}/invitations', [WorkspaceController::class, 'invite']);
        Route::post('invitations/accept', [WorkspaceController::class, 'accept']);

        Route::post('workspaces/{workspace}/teams', [TeamController::class, 'store']);
        Route::post('workspaces/{workspace}/teams/{team}/members', [TeamController::class, 'addMember']);

        Route::get('workspaces/{workspace}/teams/{team}/channels', [ChannelController::class, 'index']);
        Route::post('workspaces/{workspace}/teams/{team}/channels', [ChannelController::class, 'store']);
        Route::post('channels/{channel}/members', [ChannelController::class, 'addMember']);
        Route::get('workspaces/{workspace}/direct-channels', [ChannelController::class, 'directIndex']);
        Route::post('workspaces/{workspace}/direct-channels', [ChannelController::class, 'directStore']);

        Route::get('channels/{channel}/messages', [MessageController::class, 'index']);
        Route::post('channels/{channel}/messages', [MessageController::class, 'store'])->middleware('throttle:60,1');
        Route::get('messages/{message}/attachments/{index}', [MessageController::class, 'download']);
        Route::post('messages/{message}/vote', [MessageController::class, 'vote']);

        Route::get('gifs/search', [MediaController::class, 'gifs']);
        Route::get('stickers', [MediaController::class, 'stickers']);
    });
});
```

### AuthController

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:80',
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);
        $data['email'] = strtolower($data['email']);

        $user = User::create($data);

        return response()->json(['user' => $user, 'token' => $user->createToken('api')->plainTextToken], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::where('email', strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Invalid credentials.']);
        }

        return ['user' => $user, 'token' => $user->createToken('api')->plainTextToken];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function me(Request $request)
    {
        return $request->user();
    }
}
```

### WorkspaceController

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Invitation, Workspace, WorkspaceMember};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class WorkspaceController extends Controller
{
    public function index(Request $request)
    {
        $ids = WorkspaceMember::where('user_id', $request->user()->id)->pluck('workspace_id');

        return Workspace::whereIn('_id', $ids->all())->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:80']);

        $workspace = Workspace::create([
            'name'     => $data['name'],
            'slug'     => Str::slug($data['name']).'-'.Str::lower(Str::random(6)),
            'owner_id' => $request->user()->id,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $workspace->id,
            'user_id'      => $request->user()->id,
            'role'         => 'owner',
        ]);

        return response()->json($workspace, 201);
    }

    public function invite(Request $request, Workspace $workspace)
    {
        abort_unless(in_array($workspace->roleOf($request->user()), ['owner', 'admin'], true), 403);

        $data = $request->validate(['email' => 'required|email', 'role' => 'required|in:admin,member']);
        $email = strtolower($data['email']);
        $token = Str::random(48);

        Invitation::create([
            'workspace_id' => $workspace->id,
            'email'        => $email,
            'role'         => $data['role'],
            'token_hash'   => hash('sha256', $token),
            'invited_by'   => $request->user()->id,
            'expires_at'   => now()->addDays(7),
        ]);

        // Replace with a Mailable that links to your frontend
        Mail::raw("Your invite token: {$token}", fn ($m) => $m->to($email)->subject("Join {$workspace->name}"));

        return response()->json(['message' => 'Invitation sent'], 201);
    }

    public function accept(Request $request)
    {
        $data = $request->validate(['token' => 'required|string']);
        $user = $request->user();

        $invite = Invitation::where('token_hash', hash('sha256', $data['token']))->first();

        abort_if(! $invite || $invite->accepted_at || $invite->expires_at->isPast(), 422, 'Invalid or expired invitation.');
        abort_unless($invite->email === $user->email, 403, 'This invitation is for another email.');

        WorkspaceMember::firstOrCreate(
            ['workspace_id' => $invite->workspace_id, 'user_id' => $user->id],
            ['role' => $invite->role],
        );
        $invite->update(['accepted_at' => now()]);

        return Workspace::findOrFail($invite->workspace_id);
    }
}
```

> Add email verification before production. Without it, anyone who gets an invite token can register with the invited address if it is unused.

### TeamController

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Team, User, Workspace};
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function store(Request $request, Workspace $workspace)
    {
        abort_unless(in_array($workspace->roleOf($request->user()), ['owner', 'admin'], true), 403);
        $data = $request->validate(['name' => 'required|string|max:80']);

        return response()->json(Team::create([
            'workspace_id' => $workspace->id,
            'name'         => $data['name'],
            'member_ids'   => [$request->user()->id],
        ]), 201);
    }

    public function addMember(Request $request, Workspace $workspace, Team $team)
    {
        abort_unless($team->workspace_id === $workspace->id, 404);
        abort_unless(in_array($workspace->roleOf($request->user()), ['owner', 'admin'], true), 403);

        $data = $request->validate(['user_id' => 'required|string']);
        $user = User::findOrFail($data['user_id']);
        abort_unless($workspace->roleOf($user), 422, 'User is not in this workspace.');

        $team->update(['member_ids' => array_values(array_unique([...$team->member_ids, $user->id]))]);

        return $team;
    }
}
```

### ChannelController

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Channel, Team, User, Workspace};
use Illuminate\Http\Request;

class ChannelController extends Controller
{
    public function index(Request $request, Workspace $workspace, Team $team)
    {
        $this->ensureTeamMember($request->user(), $workspace, $team);

        return Channel::where('team_id', $team->id)->get()
            ->filter(fn (Channel $c) => $c->canAccess($request->user()))
            ->values();
    }

    public function store(Request $request, Workspace $workspace, Team $team)
    {
        $this->ensureTeamMember($request->user(), $workspace, $team);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'type' => 'required|in:public,private',
        ]);

        return response()->json(Channel::create($data + [
            'workspace_id' => $workspace->id,
            'team_id'      => $team->id,
            'member_ids'   => [$request->user()->id],
        ]), 201);
    }

    public function addMember(Request $request, Channel $channel)
    {
        abort_unless($channel->type === 'private' && $channel->canAccess($request->user()), 403);

        $data = $request->validate(['user_id' => 'required|string']);
        $user = User::findOrFail($data['user_id']);
        $team = Team::findOrFail($channel->team_id);
        abort_unless(in_array($user->id, $team->member_ids, true), 422, 'User is not in this team.');

        $channel->update(['member_ids' => array_values(array_unique([...$channel->member_ids, $user->id]))]);

        return $channel;
    }

    public function directIndex(Request $request, Workspace $workspace)
    {
        abort_unless($workspace->roleOf($request->user()), 403);

        return Channel::where('workspace_id', $workspace->id)
            ->where('type', 'direct')
            ->where('member_ids', $request->user()->id)
            ->get();
    }

    public function directStore(Request $request, Workspace $workspace)
    {
        abort_unless($workspace->roleOf($request->user()), 403);
        $data = $request->validate([
            'user_ids'   => 'required|array|min:1|max:8',
            'user_ids.*' => 'required|string|distinct',
        ]);

        $ids = collect($data['user_ids'])->push($request->user()->id)->unique()->sort()->values();

        foreach ($ids as $id) {
            $user = User::find($id);
            abort_unless($user && $workspace->roleOf($user), 422, 'All users must be workspace members.');
        }

        // One direct channel per set of people
        $channel = Channel::firstOrCreate(
            ['dm_key' => hash('sha256', $workspace->id.':'.$ids->implode(','))],
            ['workspace_id' => $workspace->id, 'type' => 'direct', 'member_ids' => $ids->all()],
        );

        return response()->json($channel, $channel->wasRecentlyCreated ? 201 : 200);
    }

    private function ensureTeamMember(User $user, Workspace $workspace, Team $team): void
    {
        abort_unless($team->workspace_id === $workspace->id, 404);
        abort_unless($workspace->roleOf($user) && in_array($user->id, $team->member_ids, true), 403);
    }
}
```

### MessageController

```php
<?php

namespace App\Http\Controllers\Api;

use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Models\{Channel, Message, PollVote, Sticker};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use MongoDB\BSON\ObjectId;

class MessageController extends Controller
{
    public function index(Request $request, Channel $channel)
    {
        abort_unless($channel->canAccess($request->user()), 403);
        $request->validate(['before' => ['nullable', 'regex:/^[a-f0-9]{24}$/i']]);

        return Message::with('user')
            ->where('channel_id', $channel->id)
            ->when($request->before, fn ($q, $id) => $q->where('_id', '<', new ObjectId($id)))
            ->orderBy('_id', 'desc')
            ->limit(50)
            ->get();
    }

    public function store(Request $request, Channel $channel)
    {
        abort_unless($channel->canAccess($request->user()), 403);

        $data = $request->validate([
            'type'           => 'required|in:text,voice,file,attachment,poll,gif,sticker',
            'body'           => 'required_if:type,text|nullable|string|max:5000',
            'files'          => 'required_if:type,voice,file,attachment|array|max:10',
            'files.*'        => $request->input('type') === 'voice'
                ? 'file|mimetypes:audio/webm,video/webm,audio/mpeg,audio/ogg,audio/mp4,audio/wav|max:10240'
                : 'file|mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip,mp3,mp4|max:25600',
            'duration'       => 'required_if:type,voice|integer|min:1|max:600',
            'poll'           => 'required_if:type,poll|array',
            'poll.question'  => 'required_if:type,poll|string|max:300',
            'poll.options'   => 'required_if:type,poll|array|min:2|max:10',
            'poll.options.*' => 'required|string|max:100',
            'poll.multiple'  => 'boolean',
            'gif'            => 'required_if:type,gif|array',
            'gif.id'         => 'required_if:type,gif|string',
            'gif.url'        => ['required_if:type,gif', 'url', 'regex:#^https://media\d*\.giphy\.com/#'],
            'sticker_id'     => 'required_if:type,sticker|string',
        ]);

        $type = $data['type'];
        $files = $request->file('files', []);
        abort_if(in_array($type, ['voice', 'file'], true) && count($files) !== 1, 422, 'Send exactly one file.');

        $attributes = [
            'channel_id' => $channel->id,
            'user_id'    => $request->user()->id,
            'type'       => $type,
            'body'       => $data['body'] ?? null,
        ];

        if (in_array($type, ['voice', 'file', 'attachment'], true)) {
            $attributes['attachments'] = collect($files)->map(fn ($file) => [
                'path'     => $file->store("chat/{$channel->id}", 'local'),
                'name'     => $file->getClientOriginalName(),
                'mime'     => $file->getMimeType(),
                'size'     => $file->getSize(),
                'duration' => $type === 'voice' ? (int) $data['duration'] : null,
            ])->all();
        }

        if ($type === 'poll') {
            $attributes['poll'] = [
                'question' => $data['poll']['question'],
                'multiple' => (bool) ($data['poll']['multiple'] ?? false),
                'options'  => collect($data['poll']['options'])->values()
                    ->map(fn ($text, $i) => ['key' => "o{$i}", 'text' => $text])->all(),
            ];
        }

        if ($type === 'gif') {
            $attributes['gif'] = ['id' => $data['gif']['id'], 'url' => $data['gif']['url']];
        }

        if ($type === 'sticker') {
            $attributes['sticker_id'] = Sticker::findOrFail($data['sticker_id'])->id;
        }

        $message = Message::create($attributes);

        broadcast(new MessageSent($message))->toOthers();

        return response()->json($message->load('user'), 201);
    }

    public function download(Request $request, Message $message, int $index)
    {
        abort_unless(Channel::findOrFail($message->channel_id)->canAccess($request->user()), 403);
        $file = $message->attachments[$index] ?? abort(404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    public function vote(Request $request, Message $message)
    {
        abort_unless(Channel::findOrFail($message->channel_id)->canAccess($request->user()), 403);
        abort_unless($message->type === 'poll', 422, 'Not a poll.');

        $keys = array_column($message->poll['options'], 'key');
        $data = $request->validate([
            'option_keys'   => 'required|array|min:1',
            'option_keys.*' => 'required|distinct|in:'.implode(',', $keys),
        ]);
        abort_if(! $message->poll['multiple'] && count($data['option_keys']) > 1, 422, 'Choose one option.');

        $userId = $request->user()->id;
        PollVote::where('message_id', $message->id)->where('user_id', $userId)->delete();

        foreach ($data['option_keys'] as $key) {
            PollVote::create(['message_id' => $message->id, 'user_id' => $userId, 'option_key' => $key]);
        }

        return ['results' => PollVote::where('message_id', $message->id)->get()->countBy('option_key')];
    }
}
```

### MediaController

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sticker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class MediaController extends Controller
{
    public function gifs(Request $request)
    {
        $data = $request->validate(['q' => 'required|string|max:50']);

        return Http::get('https://api.giphy.com/v1/gifs/search', [
            'api_key' => config('services.giphy.key'),
            'q'       => $data['q'],
            'limit'   => 20,
            'rating'  => 'g',
        ])->throw()->json('data');
    }

    public function stickers()
    {
        return Sticker::all()->groupBy('pack');
    }
}
```

## Real-time Events

`app/Events/MessageSent.php`

```php
<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\{InteractsWithSockets, PrivateChannel};
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Message $message) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.'.$this->message->channel_id)];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        // Clients fetch the full message through the API
        return ['id' => $this->message->id, 'channel_id' => $this->message->channel_id];
    }
}
```

The event carries IDs only, so file paths are never broadcast and large messages stay within WebSocket limits.

`routes/channels.php`

```php
<?php

use App\Models\{Channel, User};
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('chat.{channelId}', function (User $user, string $channelId) {
    return Channel::find($channelId)?->canAccess($user) ?? false;
});
```

Client (Laravel Echo, configured with your bearer token):

```js
Echo.private(`chat.${channelId}`)
    .listen('.message.sent', ({ id }) => {
        // fetch new messages, then render
    });
```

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
- [ ] Typing indicators and online presence
- [ ] Read receipts and unread counts
- [ ] Mentions and push notifications
- [ ] Message search

## License

MIT

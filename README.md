# 🎻 Vinsky API
<img width="2488" height="622" alt="image" src="https://github.com/user-attachments/assets/fce67391-37a1-4d8d-b28d-94b91d2acea1" />

A RESTful API for managing orchestras, their members, programs, events, and musical scores. It provides structured access control, allowing users to collaborate within orchestras, organize rehearsals and concerts, and manage shared sheet music through secure file uploads.

## 🛠️ Tech Stack
- **Backend:** PHP 8.5
- **Framework:** Laravel 13
- **Authentication:** Laravel Passport and Laravel Socialite
- **Database:** MySQL
- **Email Delivery:** Gmail API with OAuth 2.0
- **Testing:** Pest
- **Documentation:** Scribe

## 🪄 Features
- Orchestra and membership management
- Project organization
- Rehearsal and concert scheduling
- Secure PDF score storage and access control
- OAuth 2.0 authentication with Laravel Passport
- Google sign-in and registration with Laravel Socialite
- Secure one-time authentication code exchange
- Email verification with signed and expiring URLs
- Email reverification and session revocation after email address changes
- Account-specific profile management
- Role-based authorization using Laravel Policies
- Automated API documentation with Scribe
- Automated testing with Pest

## 🔐 Authentication & Account Security

### Traditional Authentication

- Email and password registration with password confirmation.
- Email verification required before login and access to protected API endpoints.
- Personal access tokens issued through Laravel Passport.
- Current access token revocation on logout.

### Google Authentication

Users can register or sign in with Google through Laravel Socialite. Google accounts are identified by their unique Google user ID rather than their email address.

The authentication flow includes:

- Session-based OAuth state validation to protect against cross-site request forgery.
- Validation of Google identity and email verification status.
- Support for verified Gmail and Google Workspace accounts.
- Short-lived, single-use authentication codes with a 60-second expiration.
- A PKCE-inspired code challenge and verifier mechanism using SHA-256.
- Atomic code consumption using cache locks to prevent replay.
- Exchange of the authentication code for a Passport access token through a dedicated API endpoint, without exposing access tokens in redirect URLs.
- Rate-limited code exchange and controlled authentication error handling.
- Protection against automatic account linking when an email address is already registered.

Google accounts are created without a local password. Their email address is managed by Google, and local password changes are unavailable. The user resource exposes `is_google_account` and `has_local_password` to support account-specific profile settings.

## ✉️ Email Verification & Delivery

Vinsky implements an email verification system to ensure that users confirm their email address before accessing the application.

### Email Verification

- Automatic delivery of verification emails upon traditional registration.
- Secure, signed verification URLs with configurable expiration.
- Restricted authentication and API access for unverified users.
- Rate-limited verification email resend with protection against account enumeration in successful resend responses.
- Configurable frontend redirection after successful verification.

### Email Address Changes

Traditional accounts can update their email address through the profile endpoint. Changing an email address:

- Requires the user's current password.
- Immediately replaces the existing email address and resets its verification status.
- Revokes all existing Passport access tokens belonging to the user.
- Triggers a verification notification to the new email address.
- Requires verification of the new address before the user can sign in again.

The profile update, verification reset and token revocation are performed within a database transaction. Email delivery takes place after the transaction; mail transport failures are reported without rolling back the profile changes. Users can request another verification email if necessary.

Updating other profile details does not require email reverification or revoke existing tokens. Google accounts cannot change their email address through the profile endpoint.

### Email Delivery

Emails are delivered through the Gmail REST API using OAuth 2.0, rather than traditional SMTP.

The integration includes:

- Custom Laravel mail transport built on Symfony Mailer.
- Automatic OAuth 2.0 access token generation using a refresh token.
- HTTPS-based email delivery without relying on SMTP ports.
- Base64URL encoding of MIME email messages.
- Error handling for authentication, connection and email delivery failures.
- Reusable Blade email templates with Vinsky branding.
- Automated tests using mocked HTTP responses.

The custom transport integrates with Laravel's native notification system, allowing future transactional emails to reuse the same delivery infrastructure.

## 🔌 Endpoints
### Auth

| Method | Endpoint | Description |
|---------|----------|-------------|
| POST | `/register` | Register a new user and send a verification email |
| POST | `/login` | Log in and get an access token (verified users with a local password only) |
| POST | `/logout` | Log out and revoke current access token |
| GET | `/email/verify/{id}/{hash}` | Verify an email address using a signed URL |
| POST | `/email/verification-notification` | Resend the verification email |
| GET | `/auth/google/redirect` | Initiate Google authentication with a code challenge |
| GET | `/auth/google/callback` | Handle the Google OAuth callback and redirect to the frontend |
| POST | `/auth/google/exchange` | Exchange a one-time code and verifier for a Passport access token |

### Profile

| Method | Endpoint | Description |
|---------|----------|-------------|
| GET | `/me` | View profile and account authentication attributes |
| PUT | `/me` | Edit profile details; email changes require the current password and reverification |
| PUT | `/me/password` | Edit password (accounts with a local password only) |
| DELETE | `/me` | Delete your account |

### Orchestras

| Method | Endpoint | Description |
|---------|----------|-------------|
| POST | `/orchestras` | Create new orchestra |
| GET | `/orchestras` | List all user’s orchestras |
| GET | `/orchestras/{orchestra}` | View orchestra details |
| PUT | `/orchestras/{orchestra}` | Edit orchestra details |
| DELETE | `/orchestras/{orchestra}` | Delete orchestra |

### Memberships

| Method | Endpoint | Description |
|---------|----------|-------------|
| POST | `/orchestras/{orchestra}/memberships` | Add membership to an orchestra |
| GET | `/memberships` | List all orchestra members |
| GET | `/memberships/{membership}` | List specific member |
| PUT | `/memberships/{membership}` | Edit membership details |
| DELETE | `/memberships/{membership}` | Delete membership |

### Programs

| Method | Endpoint | Description |
|---------|----------|-------------|
| POST | `/orchestras/{orchestra}/programs` | Create new program |
| GET | `/orchestras/{orchestra}/programs` | List all programs |
| GET | `/programs/{program}` | View program details |
| PUT | `/programs/{program}` | Edit program details |
| DELETE | `/programs/{program}` | Delete program |

### Events

| Method | Endpoint | Description |
|---------|----------|-------------|
| POST | `/programs/{program}/events` | Create new event |
| GET | `/programs/{program}/events` | List all events |
| GET | `/events/{event}` | View event details |
| PUT | `/events/{event}` | Edit event details |
| DELETE | `/events/{event}` | Delete event |

### Scores

| Method | Endpoint | Description |
|---------|----------|-------------|
| POST | `/programs/{program}/scores` | Add score |
| GET | `/programs/{program}/scores` | View all scores |
| GET | `/programs/{program}/scores/{score}/download` | Download score |
| DELETE | `/programs/{program}/scores/{score}` | Delete score |

## 🚧 Setup & Installation
### Requirements
- PHP 8.5+
- Composer
- MySQL 8.4+

### Installation

1. Clone the repository

```bash
git clone https://github.com/lbadiaestopa/vinsky-api
cd vinsky-api
```

2. Install dependencies

```bash
composer install
```

3. Configure environment variables

```bash
cp .env.example .env
php artisan key:generate
```

Edit the `.env` file and configure your local environment, especially your database credentials (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`).

```dotenv
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173
```

4. Email Configuration

To enable email delivery through Gmail API, configure the following environment variables:

```dotenv
MAIL_MAILER=gmail
MAIL_FROM_ADDRESS=your-email@gmail.com
MAIL_FROM_NAME="Vinsky"

GMAIL_CLIENT_ID=your-client-id
GMAIL_CLIENT_SECRET=your-client-secret
GMAIL_REFRESH_TOKEN=your-refresh-token
```

A Google Cloud project with the Gmail API enabled and OAuth 2.0 credentials is required. The refresh token must be authorized with the following scope:

```text
https://www.googleapis.com/auth/gmail.send
```

For local development without sending real emails, Laravel's log mailer can be used instead:

```dotenv
MAIL_MAILER=log
```

5. Google Authentication Configuration

Create a separate OAuth 2.0 client of type **Web application** in Google Cloud Console. Do not reuse the Gmail API client credentials.

Add the following authorized redirect URI to the Google OAuth client:

```text
http://localhost:8000/api/v1/auth/google/callback
```

Configure the following environment variables:

```dotenv
GOOGLE_CLIENT_ID=your-google-client-id
GOOGLE_CLIENT_SECRET=your-google-client-secret
GOOGLE_REDIRECT_URI=http://localhost:8000/api/v1/auth/google/callback

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=false
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CACHE_STORE=database
```

Google authentication uses database-backed sessions for OAuth state validation and a database-backed cache for temporary authentication codes and cache locks. The required tables are created by the application's migrations.

In production:

- `APP_URL` and `FRONTEND_URL` must point to their respective deployed applications using HTTPS.
- `GOOGLE_REDIRECT_URI` must point to the deployed API callback and exactly match an authorized redirect URI in Google Cloud Console.
- Set `SESSION_SECURE_COOKIE=true` and retain `SESSION_HTTP_ONLY=true` and `SESSION_SAME_SITE=lax`.

Never commit OAuth credentials or environment secrets to the repository.

6. Run migrations and seeders

```bash
php artisan migrate --seed
```

7. Create a Passport personal access client

```bash
php artisan passport:client --personal
```

Select `users` as the user provider if prompted. This client is required by Laravel Passport to generate personal access tokens during both traditional and Google authentication.

> **Note:** The personal access client must be recreated whenever the database is reset using `migrate:fresh`. The `migrate:fresh --seed` command deletes all existing database tables and should only be used when an intentional reset is required.

8. Start the development server

```bash
php artisan serve
```

9. Demo accounts

| Role | Email | Password |
|------|--------|----------|
| Admin | beethoven@admin.com | `password` |
| Member | mozart@member.com | `password` |
| Member | bach@member.com | `password` |

Seeded demo accounts are already email-verified and can sign in without completing the verification process.

### Base URL
The API will be available at:

```text
http://localhost:8000/api/v1/
```

## 🐳 Docker

The project is fully dockerized using Docker Compose, providing the Laravel API, MySQL database, and React frontend as separate services.

### Requirements

- Docker Desktop

### Setup

Clone both repositories into the same parent directory:

- [Vinsky API](https://github.com/lbadiaestopa/vinsky-api)
- [Vinsky Frontend](https://github.com/lbadiaestopa/vinsky-front)

```text
parent-directory/
├── vinsky-api/
└── vinsky-front/
```

Navigate to the backend directory:

```bash
cd vinsky-api
```

Configure the backend `.env` file with the environment variables described in the installation section before starting the containers. Configure the frontend environment according to its README.

Build and start the containers:

```bash
docker compose up -d --build
```

This will start the following services:

- **Backend:** Laravel API at `http://localhost:8000`
- **Frontend:** React application at `http://localhost:5173`
- **Database:** MySQL running inside Docker

To stop the containers:

```bash
docker compose down
```

To start them again:

```bash
docker compose up -d
```

### Database

The MySQL data is persisted in a Docker volume, so restarting or recreating the containers does not remove the database data.

If the database needs to be initialized from scratch, the volume can be removed and recreated:

```bash
docker compose down -v
docker compose up -d --build
```

> **Note:** Removing the volume deletes all database data, including seeded data and Passport credentials.

After resetting the database, recreate the Passport personal access client if it has not been created automatically:

```bash
docker compose exec backend php artisan passport:client --personal
```

## 🧪 Testing

Run the test suite using Pest:

```bash
php artisan test tests/Feature
```

Authentication and account security coverage includes:

- Registration, password confirmation and traditional login.
- Signed email verification links, expiration and resend behavior.
- Google authentication, identity validation and account collision handling.
- One-time code generation, expiration, verifier validation and replay prevention.
- Account-specific profile restrictions and password management.
- Email reverification, current password validation and access token revocation.
- Profile update persistence when verification email delivery fails.
- Gmail API token generation, email delivery and connection failure handling using mocked HTTP responses.

## 📖 Documentation
To generate the documentation with Scribe run:

```bash
php artisan scribe:generate
php artisan postman:fix
```

The interactive documentation will be available locally at:

```text
http://localhost:8000/docs
```

### 📮 Postman collection and environment

The collection and environment are available in the `/public/docs` directory.

1. Import both files into Postman.
2. Log in using a verified account with a local password or register a new account and complete the email verification process before logging in.
3. Copy the access token returned by the login endpoint.
4. Paste the token into the `bearer_token` environment variable.

The collection is now ready to use. The Google authentication flow is intended to be initiated through the frontend in a browser.

### OpenAPI
An OpenAPI file is also available in the `/public/docs` directory. Follow the same steps as for the Postman collection and environment, but use the OpenAPI file instead. You may have to change the `bearer_token` environment variable name to `bearerToken`.

##

👨🏻‍💻 Project developed by **Lluc Badia Estopà** - [LinkedIn](https://www.linkedin.com/in/lbadiaestopa) · [Github](https://github.com/lbadiaestopa)

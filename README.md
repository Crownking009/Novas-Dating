# 🌟 Novas Dating — Backend Deployment Guide
## PHP + SQLite on cPanel Shared Hosting

---

## 📁 File Structure

```
your-domain.com/
├── .htaccess               ← URL routing + security
├── setup.php               ← Run ONCE, then delete!
├── index.html              ← Homepage
├── discover.html           ← Discover/swipe page
├── messages.html           ← Chat page
├── signup.html             ← Registration
├── login.html              ← Sign in
├── pricing.html            ← Pricing
│
├── js/
│   └── api.js              ← Frontend API client (include in every page)
│
├── api/
│   ├── auth.php            ← Register, login, logout
│   ├── profile.php         ← Profile management + photo upload
│   ├── match.php           ← Discovery, swipe, matches
│   ├── messages.php        ← Chat and gifts
│   ├── user.php            ← Notifications, blocks, reports
│   └── admin.php           ← Admin endpoints
│
├── config/
│   └── database.php        ← SQLite config + schema
│
├── includes/
│   └── helpers.php         ← JWT, response helpers, auth middleware
│
├── admin/
│   └── index.html          ← Admin dashboard UI
│
├── uploads/
│   ├── photos/             ← User photos (auto-created)
│   └── avatars/            ← Profile avatars
│
└── data/
    └── Novas.db           ← SQLite database (auto-created)
```

---

## 🚀 Deployment Steps (cPanel)

### Step 1 — Upload Files
1. Open **cPanel → File Manager**
2. Navigate to `public_html` (or your subdomain folder)
3. Upload all files keeping the folder structure above
4. OR use **FTP** (FileZilla, Cyberduck) with your cPanel FTP credentials

### Step 2 — Set Permissions
In File Manager, right-click and set permissions (CHMOD):
- `uploads/` folder → **755**
- `data/` folder → **755** (or create it manually)
- All `.php` files → **644**
- `.htaccess` → **644**

### Step 3 — Edit setup.php
Open `setup.php` and change:
```php
$adminEmail    = 'your-real-email@domain.com';
$adminPassword = 'YourStrongPassword123!';
$adminFirst    = 'Your Name';
```

### Step 4 — Run Setup
Visit: `https://yourdomain.com/setup.php`

You should see green checkmarks. The SQLite database is created automatically.

### Step 5 — Delete setup.php ⚠️
**CRITICAL:** Delete `setup.php` from your server immediately after setup!

### Step 6 — Test
- Visit `https://yourdomain.com` → Homepage
- Visit `https://yourdomain.com/signup` → Create a test account
- Visit `https://yourdomain.com/admin/` → Admin dashboard

---

## 🔑 API Endpoints Reference

### Authentication
| Method | URL | Description |
|--------|-----|-------------|
| POST | `/api/auth.php?action=register` | Create account |
| POST | `/api/auth.php?action=login` | Sign in |
| POST | `/api/auth.php?action=logout` | Sign out |
| GET  | `/api/auth.php?action=me` | Get current user |
| POST | `/api/auth.php?action=forgot-password` | Request reset |
| POST | `/api/auth.php?action=reset-password` | Reset password |

### Profile
| Method | URL | Description |
|--------|-----|-------------|
| GET  | `/api/profile.php?action=get&id=X` | View profile |
| POST | `/api/profile.php?action=update` | Update profile |
| POST | `/api/profile.php?action=upload-photo` | Upload photo |
| DELETE | `/api/profile.php?action=delete-photo&photo_id=X` | Delete photo |
| POST | `/api/profile.php?action=boost` | Boost profile |

### Matching
| Method | URL | Description |
|--------|-----|-------------|
| GET  | `/api/match.php?action=discover` | Get profiles to swipe |
| POST | `/api/match.php?action=swipe` | Swipe (like/pass/superlike) |
| GET  | `/api/match.php?action=matches` | Get my matches |
| GET  | `/api/match.php?action=likes` | Who liked me |

### Messages
| Method | URL | Description |
|--------|-----|-------------|
| GET  | `/api/messages.php?action=list&match_id=X` | Get messages |
| POST | `/api/messages.php?action=send` | Send message |
| POST | `/api/messages.php?action=gift` | Send virtual gift |
| GET  | `/api/messages.php?action=unread` | Unread count |

---

## 🔧 Using the JS API Client

Add to every HTML page before `</body>`:
```html
<script src="/js/api.js"></script>
```

### Auto-wiring (zero config needed!)
The client automatically connects to:
- Any form with `id="signupForm"` → calls register API
- Any form with `id="loginForm"` → calls login API
- Shows errors in element with `id="loginError"` or `id="signupError"`
- Redirects to `/discover.html` on success

### Manual usage in your JS:
```javascript
// Register
await NovasAPI.auth.register({ first_name, last_name, email, password });

// Login
await NovasAPI.auth.login(email, password);

// Get discover profiles
const { profiles } = await NovasAPI.match.discover();

// Swipe
await NovasAPI.match.swipe(userId, 'like');  // like | pass | superlike

// Send message
await NovasAPI.messages.send(matchId, 'Hello! 😊');

// Update profile
await NovasAPI.profile.update({ bio: 'New bio', city: 'Lagos' });

// Upload photo
await NovasAPI.profile.uploadPhoto(fileInputElement.files[0]);
```

---

## 🛡️ Security Features
- ✅ JWT authentication (30-day tokens)
- ✅ Password hashing with bcrypt (cost 12)
- ✅ Prepared statements (no SQL injection)
- ✅ File type validation for uploads
- ✅ Input sanitization
- ✅ Rate limiting via .htaccess
- ✅ PHP execution blocked in uploads folder
- ✅ Sensitive config files blocked by .htaccess
- ✅ Age verification (18+)
- ✅ CORS headers configured
- ✅ No `display_errors` in production

## ⚙️ Requirements
- PHP 8.0+ (PHP 7.4 minimum)
- PDO SQLite extension (enabled by default on all cPanel hosts)
- mod_rewrite enabled (standard on all cPanel hosts)
- 10MB+ disk space for database and uploads

## 📧 Email Setup (Optional)
To enable password reset emails, find this line in `api/auth.php`:
```php
// mail($email, 'Reset your Novas password', "Click: https://yourdomain.com/reset-password?token=$token");
```
Uncomment it and replace `yourdomain.com` with your actual domain.
cPanel hosting includes PHP's `mail()` function by default.

---

## 🎉 You're Live!
Your Novas Dating dating platform is now fully functional with:
- User registration & authentication
- Profile management with photo uploads
- AI-powered matching algorithm
- Swipe left/right system
- Real-time chat & virtual gifts
- Notifications system
- Block & report system
- Full admin dashboard

**Admin Panel:** `https://yourdomain.com/admin/`

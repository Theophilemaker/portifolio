# Portfolio v2 – Read this before uploading

## 1. Do these 3 things first (security)
1. **Change your database password.** In the InfinityFree control panel go to MySQL Databases and change the password. The old one (`15theo...`) was inside the code and must be treated as public.
2. **Revoke both old Groq keys** at https://console.groq.com/keys, then create one new key.
3. **Fill in `htdocs/app/Config/secrets.php`** with your NEW database password and your NEW Groq key. This is the only file that holds secrets. The `/app` folder is now blocked from the web.

## 2. Upload
Upload the contents of `htdocs/` over your current `htdocs/` (File Manager or FTP).
- Your existing database **does not need any import**. New settings and the rate-limit table create themselves.
- Then **delete `htdocs/admin/fix_login.php` from the server** if it is still there (anyone could use it to reset your password). Also delete `admin/certificates.php.text1`.
- `.htaccess` files are included. If your FTP program hides dot-files, turn on "show hidden files" so they upload too.

## 3. After uploading
1. Log in to `/admin`, then go to **Change Password** (sidebar → Website) and set a strong password.
2. Go to **Site Settings** and fill in:
   - Contact email, phone, WhatsApp and address (these now show everywhere on the site)
   - Your social links (LinkedIn, YouTube, ...). Empty links are hidden automatically.
   - **Home Page Display**: how many skills/projects/certificates/etc. show before "View All".
3. Open the website and test the AI chat. If it says "not configured", re-check the key in `secrets.php`.

## What changed (short)
**Security:** password-reset backdoor removed, secrets moved to one protected file, every admin form checks its security token, spam protection by IP on contact/booking/chat, honeypot fields against bots, safe AI chat output (no HTML injection), upload folder can't run scripts, old images/CVs are deleted when replaced, logout protected, security headers.

**Bugs fixed:** AI chat never worked (key check compared the key with itself) → fixed. AI model updated to `openai/gpt-oss-20b` (Groq retired the old Llama 3 models). Missing `</html>` and `</head>`, wrong skill icon for Frontend, duplicate CSS, schema.sql missing 10 tables and had fake password hashes.

**Home page (preloader and all sections kept):**
- Skills, Services, Projects, Experience, Education, Certificates and Testimonials show only the first few items, with a **View All (n)** / **Show Less** button. Filters and search work together with it.
- Project **Details** pop-up (shows your "Detailed Description", which was never displayed before)
- Certificate **click-to-zoom** viewer, credential ID shown
- Animated numbers in the hero (Projects, Certificates, Skills, Clients) and an "Available for projects" badge
- Scroll progress bar, menu highlights the current section, floating back-to-top button, cards fade in while scrolling
- "Skip intro" button on the preloader
- AI chat suggestion buttons; "Request service" pre-selects the service in the booking form
- Booking: past dates blocked, already-confirmed time slots can't be double-booked
- Link previews for WhatsApp/LinkedIn (Open Graph), Google structured data, favicon
- Contact details and social links come from Settings (one place to edit)
- Better layout on laptops and phones; respects "reduce motion" settings
- New text translated into French, Kinyarwanda and Swahili

**Admin panel:** one shared sidebar on every page (grouped menu with red badges for unread messages, pending bookings and reviews), works on phones, new Dashboard (stats, latest messages, upcoming bookings, portfolio completeness), new **Change Password** page, Settings for contacts/socials/display limits/AI on-off, "Mark all read" and "Reply" for messages, WEBP images accepted.

## Notes
- The footer used to show `edusmartrw20@gmail.com` while the rest of the site showed `theophilen298@gmail.com`. Everything now uses the single email set in Settings.
- `python-ai/` is not used by the website (the PHP calls Groq directly). It is kept, with the hardcoded key removed.
- `fpdf.php` / `fpdf.css` are kept but unused.

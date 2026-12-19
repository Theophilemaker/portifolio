# Portfolio – final update (includes v4, v5, v6, certificates and v7)

This one package contains **every change since v3**. You can install it even if you skipped some updates.
If you already installed some of them, that's fine too: just replace the files.

## How to install
1. Back up first: Admin → Database Backup.
2. Upload the contents of this zip's `htdocs` folder into your `htdocs` and replace the files when asked.
   Your `app/Config/secrets.php`, your uploads and your settings are not in this zip, so they stay as they are.
3. Open your website once. The database updates itself, and you don't need to import anything.

## New in this final round
**For visitors and recruiters**
- **Search everything with Ctrl + K** (or the 🔍 button, or `/`): projects, articles, labs, skills, certificates, services, FAQ.
- **Developer terminal**: press **`** (the key under Esc) or use the footer link. Try `help`, `whoami`, `projects`, `skills`, `neofetch`, `hire`.
- **Case-study layout for projects**: Problem → Solution → Results with big numbers (Admin → Projects → Edit → Case study).
- **Automatic CV (PDF, English and French)** built from your data. Choose it in Admin → Profile & CV.
- **"Uses" page** (`uses.php`): your laptop, tools and resources (Admin → "Uses" Page).
- **FAQ section** with 6 starter questions you can edit (Admin → FAQ). Google can show them in search results.
- **Accessibility button** (♿): bigger text, high contrast, stop animations, underline links, easier reading.
- **Install as an app** on phones, with a friendly offline page.

**For your freelance work**
- **Proposals with online acceptance**: Quote Requests → **Proposal** → Save & email. The client clicks Accept, and their name, date, time and IP are recorded.
- **Booking confirmations with "Add to calendar"** (Google, Outlook, Apple) when you mark a booking **Confirmed**, plus an automatic **reminder the day before**.
- **Weekly report email** every Monday (or click "Email me the weekly report" in Statistics).
- **Income & Expenses**: paid invoices vs your expenses, month by month, with an export.

**Safety and maintenance**
- **Login alerts** by email, and an **Activity Log** of every login and change in admin.
- **Scheduled articles**: tick Published and choose a future date, and the article appears by itself.
- **SEO & Health check**: a score, a list of things to fix, picture sizes and a broken-link checker.

## Please do these once
1. Open **Admin → SEO & Health** and fix the red items first, especially the default password if it shows.
2. Make sure **Site Settings → Email Alerts** is set up. Reminders, reports, login alerts and proposals use it.
3. Add a **case study** to your 2–3 best projects.
4. Edit the **FAQ** answers and the **"Uses"** page so they're really yours.
5. In **Profile & CV**, choose **Automatic CV** if you like it (preview the English and French versions first).

Free hosting has no scheduled tasks, so reminders and the weekly report are sent shortly after someone visits your site. With a few visitors a day this works well.

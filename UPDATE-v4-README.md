# Portfolio update v4 – 15 new features

## How to install (5 minutes)
1. **Back up first:** Admin → Database Backup → download.
2. Upload the contents of this zip's `htdocs` folder into your `htdocs` on InfinityFree, and replace the files when asked.
   Your `app/Config/secrets.php`, your uploads and your settings are **not** in this zip, so they stay as they are.
3. Open your website once. The new database tables are created automatically, and you don't need to import anything.
4. Log in to the admin. The new menu items are marked ★ below.

## What's new

| # | Feature | Where you manage it |
|---|---------|---------------------|
| 1 | Animated numbers, "Built with" chart, year-by-year journey | Automatic. Show or hide it in ★ "Now" & Home Sections |
| 2 | Before/after slider on project pages | Projects → Edit → Before & after |
| 3 | Video demo pop-up (YouTube or .mp4) | Projects → Edit → Video demo |
| 4 | Code snippets with highlighting and a Copy button | ★ Code Snippets |
| 5 | Price calculator with a live estimate | ★ Quote Requests → Price calculator (edit your prices) |
| 6 | 3-step "Request a quote" form | ★ Quote Requests (status, reply by email or WhatsApp) |
| 7 | MTN MoMo / Airtel Money "Pay now" box with QR codes on the PDF invoice and in the portal | ★ Mobile Money |
| 8 | Private client portal (progress, updates, files, invoices, no login) | ★ Client Portal. You can also use the **Portal** button on each booking |
| 9 | Newsletter sign-up, CSV export, emailing a new article | ★ Newsletter (also the ✈ button in Articles) |
| 10 | Likes ❤️ and views on projects and articles | Automatic |
| 11 | Article comments with approval | ★ Comments |
| 12 | Voice in the AI assistant: a 🎤 button to speak and a 🔊 button to hear answers | Automatic. Works in Chrome, Edge and Safari; Kinyarwanda uses the English voice |
| 13 | "What I'm doing now" box | ★ "Now" & Home Sections |
| 14 | Availability calendar next to the booking form | Days off: Bookings → Days off. Fully booked days are marked automatically |
| 15 | Guestbook with country flags | ★ Guestbook |

Email alerts (Settings → Email Alerts) now also cover quote requests, comments and guestbook messages.

## Please do these once
- **Mobile Money:** enter your numbers in ★ Mobile Money, then scan the test QR code with your phone. It should open the dialer with `*182*1*1*number*100#`. Only the dialer opens and nothing is paid until you press call and enter your PIN. If your network uses a different menu, change the code under "Advanced".
- **Prices:** the calculator starts with example prices. Set your real prices in ★ Quote Requests → Price calculator.
- **"Now" box:** fill in what you are working on, learning and reading.

## Good to know
- Client files are stored in `app/storage/clients/`, which is private. Clients can download them only through their portal link.
- Code snippets are sent to the page in encoded form, so InfinityFree's security filter does not block the page.
- New articles are emailed 15 at a time (a free-hosting limit). The page continues by itself until everyone has received the email.

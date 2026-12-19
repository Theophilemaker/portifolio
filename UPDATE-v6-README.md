# Portfolio update v6 – Run code in the browser

Install v4 and v5 first if you haven't yet.

## How to install
1. Back up first: Admin → Database Backup.
2. Upload the contents of this zip's `htdocs` folder into your `htdocs` and replace the files when asked.
3. Open the website once. The new database columns are added automatically.

## How to use it
Admin → **Code Snippets** → edit a snippet → tick **"▶ Visitors can run this"** → Update.
For a lab's key code: Admin → **Labs** → edit → tick **"▶ Visitors can run the key code"**.

| Language | What visitors get |
|---|---|
| JavaScript | **Run**: `console.log()` output appears under the code. Stops after 5 seconds (endless loops are stopped). |
| Python | Real Python in the browser (Pyodide). The first run loads about 10 MB, then it is fast. |
| SQL | Runs on a practice database with sample tables `students` and `orders`. Common MySQL such as CURDATE(), DATE_FORMAT() and INTERVAL is translated automatically. |
| HTML / CSS | A live, clickable preview. |
| PHP, Bash, Java… | **Show result** displays the "Expected output" you type in admin. |

- **Edit**: visitors can change the code and run it again. **Reset** brings back your original code. Their changes are never saved.
- **Hidden setup code** (optional) runs before the snippet. Use it for sample data, for example to create a CSV file for Python or your own tables for SQL.

## Safety
- The code runs only in the **visitor's browser**, never on your InfinityFree server.
- It runs in a locked sandbox: no access to your site, cookies, database or admin.
- Python and SQL load their engines from cdn.jsdelivr.net (free); nothing is installed on your hosting.

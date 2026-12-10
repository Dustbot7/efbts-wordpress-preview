# EFBTS Core: social links and Members area (v1.1.0)

## Social links
Settings → **EFBTS social links**. The Facebook and Instagram icons in the footer read from two options, so volunteers can change them without touching code.
Defaults (checked against the live profiles): Facebook `https://www.facebook.com/burntreatment`, Instagram `https://www.instagram.com/efbts.ca/`.
Use the block `efbts/social-links` anywhere else (for example the header).

## Members area
- **Role:** "Members" (`efbts_member`). Capabilities: `read` and `efbts_members_area` only. Members are redirected away from wp-admin and get no admin bar.
- **Add members:** wp-admin → **Members** → Add a member. Email must end in an allowed domain (default `efbts.ca`, change under Members → Settings; empty = no restriction). The rule is also enforced when editing users in Users → Add/Edit.
- **Website page:** `/members/` (block `efbts/members-area`). Logged out: sign-in form with "Forgot your password?" (standard WordPress reset email). Logged in: upload, categories (Bylaws, Insurance, Minutes, Financials, Other; editable under Members → Categories), search, download. Any member can rename or recategorize a document; only the uploader or an administrator can delete it.
- **Uploads are private.** Files are saved with random names and a `.dat` extension in a protected folder and are only sent by PHP after a sign-in check (`/members/?efbts_dl=ID`, sent as a forced download with `nosniff`).
  1. If you set `define( 'EFBTS_MEMBERS_DIR', '/home/account/efbts-private' );` in `wp-config.php`, that folder is used.
  2. Otherwise a folder named `efbts-private` next to the WordPress folder is used when it is writable (outside the web root on most hosts, so it has no web address at all).
  3. Otherwise `wp-content/efbts-private/` is used, protected by `.htaccess` (Apache/LiteSpeed) and `web.config` (IIS) deny rules.
  **nginx does not read `.htaccess`.** If the folder is inside the web root on an nginx host, add: `location ^~ /wp-content/efbts-private/ { deny all; return 404; }`. Members → Settings shows which case applies.
- **Allowed file types:** PDF, Word, Excel, PowerPoint, ODT/ODS, TXT, CSV, RTF, PNG/JPG/GIF (filter `efbts_members_allowed_types`). Default size limit 25 MB (also limited by the host's PHP `upload_max_filesize`).
- **Back up** the `efbts-private` folder together with the database; documents are not in the Media Library.

## Possible later upgrade: "Sign in with Google"
efbts.ca mail is on Google Workspace, so members could sign in with their existing Google account instead of a separate password. It needs: a Google Cloud OAuth client (type Web, "Internal" to the efbts.ca Workspace so only efbts.ca accounts can sign in), HTTPS with the exact redirect URI registered, a plugin such as Site Kit's sign-in or "Login with Google" (or a small custom OpenID Connect flow checking the `hd=efbts.ca` claim and verified email), and a decision to auto-create Members accounts on first sign-in. Not built here; the password login stays as the fallback.

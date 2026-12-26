# Maruf Bookstore

A local PHP and MySQL bookstore prototype based on the BAIS proposal. The database has nine related tables. Only the contents of `public/` should be web-accessible.

## Run on Fedora 44 x86-64

From the project folder, run `bash start-fedora.sh`. Open [the bookstore](http://localhost:8090/). Press Ctrl+C in that terminal to stop it. The launcher downloads signed Fedora packages on first use, extracts them privately, and starts MariaDB with a local socket and TCP disabled. It uses no system services. The database persists between launches in `~/.local/share/maruf-bookstore/` or the equivalent XDG data directory. The initial demo credentials are stored in the private `accounts.txt` in that folder. If already running, open the link directly.

## Run with WampServer or a PHP and MySQL installation

1. Use PHP 8.2 or later with PDO MySQL, OpenSSL and cURL and MySQL 8.0.16+ with InnoDB and strict mode. Start the database. Keep the project outside the public web directory.
2. Skip steps 2 and 4 if using the existing database. For a new installation, import `maruf_bookstore.sql` into a clean server using phpMyAdmin's Import tab or the MySQL command line. It creates and selects `maruf_bookstore`. It does not drop any tables. Back up existing data before importing.
3. The default connection uses 127.0.0.1, database maruf_bookstore, user root and an empty password for local WampServer. Set `MARUF_USER`, `MARUF_PASSWORD` and optionally `MARUF_DSN` in the shell for another connection. Use a dedicated database user with SELECT, INSERT, UPDATE and DELETE rights for normal operation.
4. In the project directory run `php seed.php` once on the empty schema. Record the printed temporary password. Accounts are created with PHP password hashes.
5. Run `php -S 127.0.0.1:8090 -t public` and open [the bookstore](http://localhost:8090/). On Windows, use the full path to WampServer's php.exe if PHP is missing from PATH. Alternatively configure Apache's document root to point at `public/`.

## Demo PDFs

For local demonstrations, `php seed-pdfs.php` attaches the same original sample story, *The Night Shelf*, to every existing title without a PDF. The Fedora launcher does this on a fresh installation. Use the same database and private directory settings as the running app. The script leaves existing files and orders alone. Each sample is labelled **Demo**. In **Admin → Books**, select **Replace demo** to publish a real edition. Approved buyers can then download it immediately.

## Library and account

- The top-right avatar opens the account menu for every role. Use **Profile** to edit personal details and **Sign out** to end the session. Press Escape or click outside to close the menu.
- The sun or moon button beside the account menu switches themes. The browser remembers the choice. On small screens, the top-left menu opens navigation. The wishlist is inside this menu on narrow phones.

- **Admin → Books** lets you find a title and choose **Upload PDF**. Use only digital editions the store can distribute. You can also attach a PDF while adding or editing a title. Replacing it updates the file for all approved buyers. Physical titles without files remain available for collection.
- **Orders → Approve payment** gives the buyer access in **My library** and **My orders**. Those links check the current customer and order status every time. Confirmed and completed orders qualify. Cancelling a confirmed order removes future access through that order. An uploaded PDF also becomes available to past buyers.
- **My library → Upload a book** stores a personal PDF for the current customer. Try [The Night Shelf](tests/The-Night-Shelf.pdf), an original short story supplied for testing. Personal files stay separate from store titles.
- **Profile** lets you update your name, phone and photo. JPG, PNG and WebP photos up to 2 MB are accepted. An uploaded photo takes priority, followed by a verified Google profile picture and then the first initial. Existing Google customers should sign out and sign back in with Google once to refresh their picture.
- **Admin → Overview** includes sales by order date over seven or fourteen days. Only confirmed and completed orders count. The stock chart totals available copies per category. Larger catalogues group smaller categories under Other.

PDFs are limited to 25 MB. The Fedora launcher configures PHP for this size. On WampServer set `upload_max_filesize=25M` and `post_max_size=28M` in the active php.ini and restart the web server. This local prototype checks basic PDF markers and serves files as downloads. It does not scan files for malware.

### Main implementation files

| File | Purpose |
| --- | --- |
| `public/index.php` | Page selection and current account |
| `app/actions.php` | Form submissions and permission checks |
| `app/library.php` | PDF storage, buyer access and private uploads |
| `app/profile.php` | Profile page, avatar selection and photo uploads |
| `app/insights.php` | Dashboard totals and graphs |
| `app/dashboard.php` | Account tabs, orders and requests |
| `app/navigation.php` | Main menu, sidebar and logo |
| `public/assets/` | CSS, JavaScript and photos |

## Google sign-in

1. Open [Google Auth Platform clients](https://console.cloud.google.com/auth/clients) and select the web client corresponding to the public ID in `app/google.php`. You can override that ID with `GOOGLE_CLIENT_ID`.
2. Under **Authorized JavaScript origins**, add `http://localhost` and `http://localhost:8090`. Save and use the localhost link above. A **no registered origin** error means Google has not accepted the origin. Check the spelling, port, and selected client.
3. While the app is in testing, add permitted email addresses under **Audience → Test users**. Open [Sign in](http://localhost:8090/?p=login) and choose **Continue with Google**.

This integration uses [Google Identity Services](https://developers.google.com/identity/gsi/web/guides/get-google-api-clientid) with a JavaScript callback. No client secret is required. The server checks the signed ID token and the session nonce. New Google accounts receive the customer role. Linking an existing customer requires the account password. Staff and administrators use password login.

## Private files and payments

The database still has nine tables. The Fedora launcher sets `MARUF_FILES` to the private directory in the local Maruf data folder. Other setups default to `private/` alongside `app/`. Keep it outside the web root and back it up together with its database. It holds wishlists, Google account links and photo URLs, uploaded avatars, receipts and PDFs. Use a different folder for each database.

Staff compare a submitted receipt with the actual transfer before approving payment. The application does not transfer money or automatically verify funds. Admins can configure payment instructions in `app/store.php`. Use test images when demonstrating the prototype.

## Demonstration

| Login | What to try |
| --- | --- |
| Visitor | Search by author, browse categories, combine filters and sort by price. Adding a book saves the selection and prompts for sign-in. |
| customer@maruf.test | Register or sign in, save favorites and submit a multi-book order with a receipt, request an unlisted book and write a review. The dashboard shows personal submissions. |
| reader@maruf.test | Check that another customer cannot see the first account's orders or requests. |
| staff@maruf.test | Open Orders to approve payment, decline a receipt for resubmission, complete a collection or cancel an order. Open Book requests to follow up with customers. |
| admin@maruf.test | Manage inventory, categories, users, announcements, homepage selections and reviews. View order, stock and rating reports. |

The example prices, metadata, stock, reviews and announcements are illustrative. Covers illustrate the titles and may show a different edition. Replace contact and payment details in [app/store.php](app/store.php) once confirmed. Admins can enter an HTTPS cover URL or reference a file in `public/covers/` with a path such as `covers/example.jpg`.

## Business rules

- Registration always creates a customer. PHP reads the current role from the database on each request. Every protected action checks authorization and every POST checks a session token.
- Orders are for listed titles. Unlisted titles go through Book requests. Only registered customers can submit either, and only approved reviews contribute to ratings.
- Updating quantities takes effect with **Update bag**. Checkout locks book rows in ID order and checks prices and stock before deducting each quantity. MySQL calculates line totals and order totals. Exceptions roll back the order, every item and every stock change.
- New orders require a JPG or PNG receipt up to 2 MB. Orders start pending. Approval changes the order to confirmed. Declining the receipt leaves the reservation pending and allows its owner to upload a replacement. Staff mark the order completed upon collection. Cancelling a pending or confirmed order returns stock once. Cancelled and completed orders are final. Staff arrange payment and collection directly. There is no online payment, automated delivery or shipment tracking.
- A book with zero stock cannot be ordered. Editing a stale stock count requires refreshing the form. Books referenced by orders and categories in use cannot be deleted. Review and recommendation records follow the schema's cascade rules.
- New arrivals use the book flag. An explicit bestseller recommendation overrides the bestseller flag, including when inactive. Featured books and staff picks use active recommendations ordered by display position.
- Demo users share an initial password. Keep this prototype local. Replace demo accounts, credentials and data before any public deployment.

## Test suite

[tests/workflows.py](tests/workflows.py) uses Python 3, requests and beautifulsoup4. It changes records and requires a **fresh disposable database**. Use a separate database instance or replace the database name in a copy of the schema with `maruf_test` and set `MARUF_DSN` accordingly for both seed and server. Set `MARUF_FILES` to a fresh private test directory. Set `MARUF_DEMO_PASSWORD` to a temporary 10–72 byte password before seeding and keep it set for the tests. Run the separate PHP server on port 8093. With `TEST_STORE=http://127.0.0.1:8093/`, run `python3 tests/workflows.py`.

The tests exercise PDF access, private uploads, photo changes, chart rendering, permissions, customer isolation, stale prices and inventory, transaction rollback, cancellation and restoration, account administration, content publication, moderation and reports. Development verification used PHP 8.5 and MariaDB 11.8. WampServer and Oracle MySQL were not separately tested.


Use `php tests/google.php` for offline signature and claim checks using an ephemeral test key. Live Google login requires a registered localhost origin and a permitted Google account.

## Image sources

- [Open books by Debby Hudson](https://unsplash.com/photos/two-opened-books-mLoWrEOtdTw) and [bookshelves on Unsplash](https://images.unsplash.com/photo-1507842217343-583bb7270b66).
- [Open Library Covers](https://openlibrary.org/dev/docs/api/covers), [Fikir Eske Mekaber on Sheromeda](https://sheromeda.com/products/fikir-eske-mekaber) and [Oromay from Soho Press](https://sohopress.com/books/oromay/). Use store-approved images for public deployment.
# marifbookstore

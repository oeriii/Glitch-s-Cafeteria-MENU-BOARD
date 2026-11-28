
Whoow Sabaw Glitch’s Cafeteria

Easy-to-Understand Project README

This project is an online ordering website and cashier system for the
cafeteria on the 9th floor of CIIT’s Glitch Tower.

It was made using PHP, MySQL/MariaDB, HTML, CSS, and JavaScript. The
website has three main parts:

  -----------------------------------------------------------------------
  Part of the system      Who uses it?            Where to go
  ----------------------- ----------------------- -----------------------
  Student website         CIIT students           /login.php then
                                                  /index.php

  Staff POS (cashier      Cafeteria staff         /staff-login.php then
  screen)                                         /pos/index.php

  Manager dashboard       Cafeteria manager       /staff-login.php then
                                                  /admin/index.php
  -----------------------------------------------------------------------

Important: Students do not pay online. They place their orders on the
website, pay in cash at the counter, and collect their food within 60
minutes.

Google sign-in for students is already set up in the deployed version.
You do not need to create Google login credentials again.

------------------------------------------------------------------------

1. What you need to run the project

If you want to run the project on your own computer, you need:

-   PHP 8.1 or newer.
-   MySQL 8 or MariaDB 10.6 or newer.
-   PHP extensions: pdo_mysql, curl, fileinfo, and mbstring.
-   XAMPP is a convenient option because it includes Apache, PHP, and
    MySQL.

2. Running the project with XAMPP

1.  Copy the glitchs-cafeteria project folder into XAMPP’s htdocs
    folder.

2.  Open the XAMPP Control Panel.

3.  Start Apache and MySQL.

4.  Open phpMyAdmin in your browser.

5.  Create a database named glitchs_cafeteria. If phpMyAdmin asks for a
    collation, choose utf8mb4_unicode_ci.

6.  Open the new database and import these files in this order:

    -   sql/schema.sql
    -   sql/seed.sql

7.  Copy .env.example and rename the copy to .env.

8.  Open .env and check the local settings. For a normal XAMPP setup,
    they may look like this:

        APP_URL=http://localhost/glitchs-cafeteria
        DB_USER=root
        DB_PASS=

9.  Visit http://localhost/glitchs-cafeteria/ in your browser.

The root .htaccess file sends website requests to the public folder. It
also blocks visitors from directly opening private project folders and
files such as src/, sql/, bin/, and .env.

3. Another way to run it: PHP’s built-in server

You can also run the project without using XAMPP’s Apache server. Open a
terminal in the project folder and run:

    cp .env.example .env

Edit .env if your database username or password is different. Then
create the database:

    mysql -u root -e "CREATE DATABASE glitchs_cafeteria CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

Install the database tables and sample data:

    php bin/install.php --yes

Warning: The install command removes existing tables before creating
them again. Do not run it on a database that contains data you need to
keep.

Start the website:

    php -S localhost:8000 -t public

Then open http://localhost:8000.

4. Demo accounts for local testing

These accounts are for testing the local project:

  Account type   Email                                Password
  -------------- ------------------------------------ -----------------
  Staff          staff.demo@glitchscafeteria.test     StaffDemo123!
  Manager        manager.demo@glitchscafeteria.test   ManagerDemo123!

The manager also needs a separate authorization code before permanently
deleting an order. The default code is:

    GLITCH-DELETE-2026

Change this code before using the system for real. To create a secure
hashed version of your new code, run:

    php bin/hash-code.php "YOUR-NEW-CODE"

Copy the output line into .env. The system stores the hashed version,
not the original code. The code is not placed in the website’s visible
frontend files or directly in the database.

------------------------------------------------------------------------

5. Automatic tasks the system should run

Orders automatically expire after 60 minutes. The system sets an expiry
time when an order is created.

The expiry check also runs when someone uses the student website, staff
POS, or manager dashboard. This means the system can still check orders
while someone has the website open.

It is also recommended to schedule these commands so they can run even
when nobody is using the website:

    * * * * *  php /path/to/glitchs-cafeteria/bin/expire-orders.php  >/dev/null 2>&1
    0 3 * * *  php /path/to/glitchs-cafeteria/bin/purge-student-data.php >/dev/null 2>&1

-   The first command checks for expired orders every minute.
-   The second command runs the student-data cleanup once a day at 3:00
    AM.

On Windows, you can use Task Scheduler to run the expiry command:

    C:\xampp\php\php.exe C:\xampp\htdocs\glitchs-cafeteria\bin\expire-orders.php

------------------------------------------------------------------------

6. What students can do

The student website is where students browse the menu and place orders.

-   The page has a navigation bar, food categories, a promotional
    banner, food pictures, and a search feature.
-   The cart stays visible on the right side. On phones, it appears as a
    bar at the bottom.
-   The only food categories are Meals, Snacks, and Drinks. There are no
    Party Tray, Catering, Sizzling, or Paluto sections.
-   The ₱80 Student Meal includes rice, two ulam, one slice of fruit,
    and one drink.
-   Students must choose exactly two different ulam options. Both
    choices must be available.
-   The system checks the ulam choices when the student adds the meal to
    the cart and again when they check out. This prevents invalid
    choices from being submitted.
-   During checkout, a panel shows the order summary. Students can add
    notes and agree to pay at the counter.
-   After ordering, students see a confirmation page. It shows their
    order number, a 60-minute countdown, order details, total price, and
    instructions for claiming the food.
-   Students can follow the order status: Received → Ready → Claimed.
-   Students can also view their previous orders.
-   Students can cancel an order only while its status is NEW.

7. What cafeteria staff can do

The staff POS is designed mainly for tablets and the cashier counter.

-   New orders show up automatically. Staff do not need to refresh the
    page. The screen checks for new orders every 3 seconds and can play
    a sound when an order arrives.
-   Each order shows its order number, student’s name, partly hidden
    student number, ordered items, selected ulam, total price, order
    time, countdown, and current status.
-   Staff can use the buttons shown on each order:
    -   CANCEL ORDER: cancel the order.
    -   READY FOR PICKUP: tell the student the food is ready.
    -   CLAIMED: mark the order as collected and paid.
-   When staff press CLAIMED, the system asks them to confirm the
    payment by pressing CONFIRM ₱200 PAID. The displayed confirmation
    amount is based on the order total. Staff cannot change the payment
    amount.
-   When cancelling, staff may enter a reason. The cancelled order is
    still saved in the records, and its reserved stock is returned.
-   Staff can switch between tabs for Active, New, Ready, Today’s
    History, and Availability.
-   In the Availability tab, staff can quickly mark products and ulam as
    AVAILABLE or SOLD OUT.
-   Orders with less than 3 minutes remaining turn red.
-   Expired orders are automatically removed from the active order list.

8. What the manager can do

The manager dashboard is used to monitor sales, manage the menu, and
control the system.

Overview

The main page shows useful information such as:

-   Sales for the day.
-   Number of orders.
-   Orders that are still waiting.
-   Orders that have been claimed.
-   Current active orders.
-   Best-selling products.
-   Most selected ulam.
-   Items with low stock.

Orders

The manager can:

-   View orders and filter them by status or date.
-   Search using the order number, student’s name, or student number.
-   Move through order pages using pagination.
-   Open an order to see its details and status history.
-   Download order records as a CSV file, which can be opened in
    spreadsheet programs such as Excel.

The CSV export has protection against formula injection. This helps
prevent spreadsheet programs from treating dangerous text as a command.

Menu

The manager can:

-   Add new products or edit existing ones.
-   Upload product pictures.
-   Change prices and stock quantities.
-   Mark products as featured.
-   Mark products as available or sold out.
-   Manage the ulam choices.
-   Change category names, descriptions, order, and visibility.

Uploaded images must be JPG, PNG, or WEBP files and must be 3 MB or
smaller. The system checks the file type and gives the uploaded image a
random filename. PHP files are blocked from running inside the uploads
folder.

Availability

The manager can quickly change whether products and ulam are available
and update their stock.

Settings

The manager can change:

-   Cafeteria branch details.
-   Notification preferences.
-   Whether the system accepts new orders.
-   How many minutes students have to claim an order.
-   The maximum number of units of one product per checkout.
-   Checkout limits to prevent repeated requests.
-   The waiting period after too many cancellations.
-   Staff accounts, including creating accounts, deactivating accounts,
    and resetting passwords.
-   Student-data retention settings.
-   Recent activity records.

Permanently deleting an order

Permanent deletion is restricted. The person must be logged in as a
manager, enter the separate authorization code, and provide a reason.

The system records the manager, date and time, order number, reason, and
a copy of the order details in the audit log.

------------------------------------------------------------------------

9. Rules that help prevent misuse

The system checks these rules on the server, not just in the browser.
This matters because someone could try to bypass the website buttons and
send requests directly.

  -----------------------------------------------------------------------
  Rule                                What it means
  ----------------------------------- -----------------------------------
  One active order per student        A student can only have one order
                                      with a NEW or READY status at a
                                      time.

  Maximum of 5 units per product      A checkout can contain up to 5
                                      units of one product. The manager
                                      can change this limit.

  Checkout limit                      A student can only submit a limited
                                      number of checkouts within 10
                                      minutes. The default is 5.

  Cancellation cooldown               After 3 cancellations within 24
                                      hours, the student may have to wait
                                      before ordering again.

  No duplicate checkout               A unique ID is used to stop the
                                      same checkout from being submitted
                                      twice.

  No editing submitted orders         Students cannot change an order
                                      after submitting it. They can only
                                      cancel it while it is NEW.

  Check stock before checkout         The system checks stock and
                                      availability again before accepting
                                      an order.

  Return reserved stock               If an order is cancelled or
                                      expires, its reserved stock is
                                      returned.
  -----------------------------------------------------------------------

10. Staff and manager access

Staff and managers do not have the same permissions.

Staff can: - View orders. - Cancel orders. - Mark orders as ready. -
Mark orders as claimed. - Change product and ulam availability.

Staff cannot: - Permanently delete orders. - Change completed
transactions. - Edit payment amounts. - Open manager pages. - Export
manager reports. - Use manager-only API actions.

If staff try to access a restricted page or send a restricted request
directly, the server rejects it with a 403 Forbidden response.

------------------------------------------------------------------------

11. How the system protects information

The project includes several security measures:

-   Passwords are stored as secure bcrypt hashes. The system can update
    older password hashes when a user logs in.
-   Staff login attempts are limited to 5 failed attempts within 15
    minutes for each email/IP combination.
-   Sessions use security settings to make them harder to steal or
    reuse. The session ID changes after login, and inactive sessions
    expire after 2 hours.
-   The system uses CSRF tokens on form submissions and API requests.
    These help prevent another website from secretly submitting actions
    using a user’s session.
-   Database queries use PDO prepared statements. These help protect the
    database from SQL injection.
-   The server checks user input and permissions on every page and
    request.
-   Security headers help prevent certain browser-based attacks.
-   The staff POS only displays partly hidden student numbers. Full
    student numbers are visible only to the student and manager.
-   The audit log records important actions such as logins, order
    changes, price changes, availability changes, settings updates,
    staff changes, exports, deletions, and data cleanup.

------------------------------------------------------------------------

12. Student data cleanup

The manager dashboard has a Student data retention setting. It stores
the approved pilot end date and how long student information should be
kept afterward.

When the manager uses Secure removal, the system:

-   Deletes student accounts and profiles.
-   Replaces student names on old orders with Removed student.
-   Clears student numbers and order notes from those old orders.
-   Keeps sales totals so they can still be used in reports.
-   Does not delete active orders.

Secure removal requires the manager’s authorization code and requires
the manager to type PURGE.

You can also run the cleanup commands from the terminal:

    php bin/purge-student-data.php

This removes eligible inactive student data.

    php bin/purge-student-data.php --all

This is for cleaning up all eligible student data at the end of the
pilot. It normally runs only after the pilot end date and the retention
period have passed. The --force option can override that timing check,
so use it carefully.

Set the dates and retention period based on the school’s approval
letter.

------------------------------------------------------------------------

13. Testing the project

The project has an end-to-end test with 69 checks. It tests the main
ordering process and several security rules.

Start the local server:

    php -S 127.0.0.1:8000 -t public

In another terminal, run:

    php tests/e2e.php

Warning: The test resets the database. Do not run it on a database
containing information you want to keep.

The test checks:

-   Sign-in restrictions and student registration.
-   Browsing the menu.
-   Ordering the ₱80 Student Meal.
-   Rejecting one ulam, three ulam, or duplicate ulam choices.
-   Cart quantity limits.
-   Checkout and order number creation.
-   Protection against duplicate checkout submissions.
-   New orders appearing in the staff POS.
-   Marking an order as ready and then claimed with payment.
-   Order expiry after 60 minutes and returning reserved stock.
-   Cancellation cooldowns and checkout limits.
-   Login lockout after too many failed attempts.
-   Staff and manager permission restrictions.
-   CSRF protection and attempts to bypass the normal website using
    direct API requests.
-   Manager reports, CSV export, and protected order deletion with audit
    records.

------------------------------------------------------------------------

14. Project folder guide

Here is a simple explanation of the main folders and files:

    public/                 Files that the website can show to visitors
      index.php             Student menu and storefront
      order.php             Order confirmation page
      orders.php            Student order history
      login.php             Student login page
      register.php          Student registration page
      staff-login.php       Staff and manager login page
      logout.php            Logs the user out
      auth/                 Login-related files, including Google sign-in
      pos/index.php         Staff cashier screen
      admin/                Manager dashboard pages
      api/                  Files that handle requests from the website
      assets/               CSS, JavaScript, and images
      uploads/products/     Product pictures uploaded by the manager

    src/                    Main PHP code used by different parts of the system
    sql/schema.sql          Instructions for creating the database tables
    sql/seed.sql            Sample accounts, menu items, and starting settings
    bin/                    Commands for installation and automatic cleanup tasks
    tests/e2e.php           Automated test for the complete ordering process

Database tables

The database stores different kinds of information in separate tables:

-   roles: staff and manager roles.
-   users: login accounts.
-   student_profiles: student information.
-   menu_categories: food categories.
-   products: food and drink items.
-   inventory: stock information.
-   meal_components: available ulam choices.
-   cart_items and cart_item_components: items currently in a cart and
    their selected options.
-   orders: order records.
-   order_items: items included in an order, including the price at the
    time of ordering.
-   order_item_components: selected ulam saved with an order.
-   payments: payment records.
-   audit_logs: records of important actions.
-   system_settings: system configuration.
-   login_attempts: records used to limit repeated login attempts.
-   rate_limits: records used to limit repeated actions.

------------------------------------------------------------------------

15. Before using the system for real

Before opening the system for actual use:

-   Replace the sample menu pictures with real food photos. The current
    pictures are illustrated placeholders. You can change them in Menu →
    Edit → Image.
-   Set APP_ENV=production in the environment settings.
-   Use HTTPS so information sent between the browser and server is
    encrypted.
-   Change the manager’s default deletion authorization code.
-   Replace or deactivate the demo staff and manager accounts through
    Settings → Staff management.
-   Make sure the database and student-data retention settings match the
    school’s approved requirements.

The project uses Montserrat and Playfair Display fonts from Google
Fonts. If the website is offline and cannot load them, it uses fallback
fonts instead.

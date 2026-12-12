# MyHome

MyHome is an accommodation booking and rental management website for Sabah, Malaysia. Guests can search for hotels, homestays, and apartments by location, travel dates, and number of guests. Listings show nightly or monthly rates, and eligible stays display current offers.

[Open the live MyHome website](https://myhome-sabah.ct.ws/)

**Course** · AMCS2194 Mini Project  
**Team** · Liau Li Jia, Lim Suk Yi, and Tammy Hsu Tian Ru  
**Stack** · PHP, MySQL / MariaDB, HTML, CSS, and JavaScript. PHPMailer handles email, and Pannellum displays supported panoramas.

## System modules

| Module | What you can do in MyHome |
|---|---|
| Guest Account Management | Register, verify your email with a one-time code, sign in, manage your profile, submit your identity card (IC), and reset your password. |
| Property Owner Account Management | Register as an owner, manage your profile and account settings, and submit your IC and Business Profile for review. |
| Accommodation Management | Browse and compare stays as a guest. As an owner, manage listings, rooms, photos, rental rates, and availability, and submit Property Evidence for each listing. |
| Booking Management | Make a reservation, complete a simulated payment, view the receipt, track the reservation in **My Bookings**, and check in or out when eligible. Owners can view **Reservations** and the **Availability Calendar**. |
| Review and Rating Management | Review a completed stay as a guest. Owners can reply to reviews and use **Feedback & Improvements** to track issues and follow-up work. |
| Promotion Management | Create owner discounts, join eligible event campaigns, and review promotion performance. **Business Growth** provides discount recommendations. |

The site also includes **Hom**, the MyHome assistant for stay discovery and trip planning, **My Favourites**, **Compare Stays**, guest–owner **Messages**, and a display currency selector. A 360° tour is available on listings that have one configured.

## Verification and publishing

1. **Guests and owners** verify their email after registering. They can submit their IC during onboarding or later. Guests can browse stays while waiting for approval, and checkout requires a verified IC.
2. **Property owners** submit one Business Profile for their account and Property Evidence for each accommodation they want to publish. The evidence is reviewed against the listing’s current address.
3. **Administrators** use the **Verification Review** dashboard to review **IC Verification**, **Business Profiles**, and **Property Evidence**. If a submission is rejected, the user can read the reason, correct it, and resubmit.
4. **MyHome** automatically publishes a listing submitted for publication once the owner’s IC, Business Profile, and evidence for that listing are approved. The owner receives an in-site notification when the accommodation is published.

## Booking workflow

Search for a stay, open its details, and choose a room type if prompted. Select **Book Now**, confirm the booking details, and complete the simulated checkout. The confirmation page provides a receipt. Open **My Bookings** to track the stay and use the available check-in or check-out action on the scheduled date. After checkout, the guest can leave a review.

Payments and deposit amounts shown in the application are for demonstration. Checkout does not charge real money.

## Run locally with XAMPP

### Requirements

- XAMPP with Apache, PHP 8.x, and MySQL or MariaDB.
- PHP extensions used by the application, including `mysqli`, `mbstring`, and `openssl` for SMTP.
- Composer if you need to restore the PHP dependencies.
- Internet access and working outbound SMTP for email OTP delivery.

### Setup

1. Clone or download the project. Place it in `C:\xampp\htdocs\MyHomeWebsite\` with `index.php` directly inside `MyHomeWebsite`.
2. Start **Apache** and **MySQL** in XAMPP. Open [phpMyAdmin](http://localhost/phpmyadmin/), create a database such as `myhome_db`, and import the sanitised MyHome SQL export supplied for the project. Use an export that matches this version of the source.
3. If your database export predates the verification workflow, import `sql/MYHOME_COMPLETE_VERIFICATION.sql` followed by `sql/MYHOME_AUTO_PUBLISH.sql` in that database. A complete export may already contain these changes.
4. Set the database host, name, username, and password in `config/db.php` to match your local MySQL setup.
5. If `vendor/autoload.php` or PHPMailer is missing, run `composer install` from the project directory using the included `composer.json` and `composer.lock`.
6. Open [MyHome on localhost](http://localhost/MyHomeWebsite/).

### Email OTP

The included mailer uses Gmail SMTP. Set `MYHOME_SMTP_USER` to the sender email address and `MYHOME_SMTP_PASSWORD` to the sender’s Gmail app password in the PHP web server environment. For local XAMPP, the mailer also reads `C:\xampp\myhome-smtp.ini`, outside `htdocs`, with the keys `smtp_user` and `smtp_password`.

### Admin access for a local demo

Use the **Admin** link on the login page. If your local database has no admin account, run `php tools/create_admin.php admin@example.test` from the project directory after applying the verification schema. The script prints a generated password for that local account.

Keep database credentials, SMTP app passwords, real user records, IC files, and private verification documents out of the repository. Use demonstration records and documents for testing.

## Quick demo checks

| Try this | Expected result |
|---|---|
| Search from the homepage | The results reflect the selected location, dates, guest count, and accommodation type. |
| Register and verify a guest email | With SMTP configured, the guest receives a code and can verify the email address. |
| Submit an IC as a guest | The submission appears in **IC Verification**, and checkout becomes available to the guest when the IC is approved and the booking meets the other requirements. |
| Submit a listing for publication as an owner | Once the required reviews are approved, the listing becomes available and the owner receives a publication notification. |
| Reject a verification submission with a reason | The submitter can see the reason and resubmit the affected item. |
| Complete a simulated booking | A confirmation and receipt are available, and the reservation appears in **My Bookings**. |
| Submit a review after checkout | The guest can rate the stay, and the owner can view and reply to the review. |

## Source layout

| Path | Contents |
|---|---|
| `index.php`, `accommodation/` | Public homepage, search, stay details, virtual tours, and listing management. |
| `auth/`, `customer/`, `owner/`, `admin/` | Authentication and the guest, property owner, and administrator workspaces. |
| `booking/`, `payment/`, `reviews/` | Booking, simulated checkout and payment records, and review functions. |
| `includes/`, `config/` | Shared PHP logic and site configuration. |
| `assets/`, `css/`, `js/`, `images/` | Front-end assets. |
| `sql/` | Database updates and migrations. |
| `vendor/` | Dependency files, including the Composer autoloader and PHPMailer. |

MyHome was developed for academic demonstration and is hosted on InfinityFree.

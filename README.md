# MyHome Website

### Search · Compare · Book · Stay

A web-based accommodation booking and rental management system in Sabah, Malaysia.

`PHP` `MySQL` `JavaScript` `XAMPP` `InfinityFree` `AMCS2194` `TAR UMT`

[GitHub Repository](https://github.com/NAMKHA2550/MyHomeWebsite) | [Live Website](https://myhome-sabah.ct.ws/)

---

## Project Overview

MyHome is a web-based accommodation booking and rental management system for Sabah, Malaysia. From the homepage, visitors can search by accommodation type, location, check-in and check-out dates, and number of guests. Listings show nightly or monthly rates and display current offers when available.

Guests use **Compare Stays**, **My Favourites**, and **My Bookings** to plan and manage their stays. Property owners use **Accommodation**, **Reservations**, and **Availability Calendar** to manage listings and bookings. Administrators review identity cards (ICs), Business Profiles, and Property Evidence in **Verification Review**.

This README explains how to run MyHome locally and test its main workflows.

## Highlights

- **Hom, the MyHome assistant** helps guests find stays and plan trips.
- **360° virtual tours** let guests explore listings that have a tour configured.
- **Promotions** let owners create offers for selected accommodations, join eligible seasonal campaigns, and see discount recommendations.
- **Business Growth** shows discount performance, and the **Sales Analytics Dashboard** reports sales and revenue.
- **Feedback & Improvements** shows review trends and lets owners track improvement tasks.
- **My Bookings** displays reservations and gives guests access to check-in and check-out actions when eligible.
- **Choose display currency** changes how prices are shown. The checkout total is in MYR.
- **Messages** connects guests with property owners.
- **Email OTP** verifies an email address at registration and supports password reset and account reactivation.
- **Verification Review** lets an Admin approve or reject ICs, Business Profiles, and evidence submitted for individual properties.

---

## 1. Project Information

| Item | Description |
|---|---|
| Project Name | MyHome Website |
| Course | AMCS2194 Mini Project |
| Institution | Tunku Abdul Rahman University of Management and Technology (TAR UMT) |
| Project Type | Accommodation Booking and Rental Management System |
| Target Location | Sabah, Malaysia |
| GitHub Repository | https://github.com/NAMKHA2550/MyHomeWebsite |
| Live Website | https://myhome-sabah.ct.ws/ |
| Development Environment | Windows and XAMPP |
| Hosting Platform | InfinityFree |

### Development Team

| Team Member | Student ID |
|---|---|
| Lim Suk Yi | 25SMD05847|
| Liau Li Jia | 25SMD04821 |
| Tammy Hsu Tian Ru | 25SMD06428 |

### System Modules

| Module | Main Functions |
|---|---|
| Guest Account Management | Registration, login, email verification, identity verification and profile management. |
| Home Owner Account Management | Registration, email OTP, My Profile, IC verification, Business Profile, and account settings. |
| Accommodation Management | Search and compare stays. Owners manage listings, rooms, photos, nightly or monthly rates, availability, and property evidence. |
| Booking Management | Reservations, simulated payments, booking records, cancellation, self check-in and check-out. |
| Review and Rating Management | Guest reviews, ratings, home owner responses, feedback analytics and improvement tracking. |
| Promotion Management | Discount creation, special event campaigns, discount recommendations and performance analysis. |

---

## 2. System Requirements

| Software / Component | Requirement |
|---|---|
| Operating System | Windows 10 or Windows 11 |
| Web Server | Apache |
| Development Environment | XAMPP |
| PHP | PHP 8.x |
| Database | MySQL / MariaDB |
| Database Administration | phpMyAdmin |
| Web Browser | Google Chrome, Microsoft Edge or Firefox |
| Code Editor | Visual Studio Code (optional) |
| GitHub Desktop | Optional, for repository management |
| Internet Connection | Required for the hosted site and for sending OTP emails through SMTP |
| Composer | Needed if the bundled PHP dependencies must be restored |

### Technologies and Libraries

- HTML5
- CSS3
- JavaScript
- PHP
- MySQL / MariaDB
- PHPMailer
- Pannellum

The payment workflow is a simulation for academic demonstrations.

---

## 3. Project Folder Structure

```text
MyHomeWebsite/
├── accommodation/
├── admin/
├── assets/
├── auth/
├── booking/
├── config/
├── css/
├── customer/
├── images/
├── includes/
├── js/
├── owner/
├── payment/
├── reviews/
├── sql/
├── uploads/
├── vendor/
│   ├── composer/
│   ├── facility-icons/
│   ├── phpmailer/
│   └── autoload.php
├── composer.json
├── composer.lock
├── .htaccess
├── index.php
├── about.php
├── login.php
├── logout.php
├── register.php
├── forgot_password.php
├── reset_password.php
├── verify_email.php
├── verify_reset_otp.php
├── privacy.php
├── terms.php
├── virtual_tour.php
└── README.md
```

### Folder Description

| Folder | Description |
|---|---|
| accommodation | Accommodation listings and management functions. |
| admin | Administrator management and verification functions. |
| assets | Website resources and supporting assets. |
| auth | Authentication and account verification functions. |
| booking | Reservation and booking management functions. |
| config | Database and system configuration. |
| css | Website stylesheets. |
| customer | Guest dashboard and account functions. |
| images | Website images and visual resources. |
| includes | Shared PHP components and supporting functions. |
| js | JavaScript files and interactive functions. |
| owner | Home owner dashboard and management functions. |
| payment | Simulated payment processing and payment records. |
| reviews | Review and rating management functions. |
| sql | Database exports and migration scripts. |
| uploads | Media referenced by accommodation and other pages. For a shared demo, include only files cleared for sharing. |
| vendor | Third-party libraries, including PHPMailer and the Composer autoloader. |

---

## 4. Installation and Setup

### Step 1: Install XAMPP

1. Download XAMPP from https://www.apachefriends.org/.
2. Install XAMPP on your computer.
3. Open the XAMPP Control Panel.
4. Start Apache and MySQL.

### Step 2: Download the Project

1. Open the MyHome GitHub repository.
2. Click the green **Code** button.
3. Select **Download ZIP**.
4. Extract the downloaded ZIP file.
5. Rename the extracted folder to `MyHomeWebsite`.

Alternatively, clone the repository using:

```bash
git clone https://github.com/NAMKHA2550/MyHomeWebsite.git
```

### Step 3: Place the Project in XAMPP

Copy the MyHomeWebsite folder into:

```text
C:\xampp\htdocs\
```

The final project location should be:

```text
C:\xampp\htdocs\MyHomeWebsite\
```

Ensure that `index.php` is located directly inside the MyHomeWebsite folder.

### Step 4: Create the Database

1. Open your web browser.
2. Navigate to http://localhost/phpmyadmin/.
3. Click **New** in the left sidebar.
4. Enter the database name:

```text
myhome_db
```

5. Click **Create**.
6. Select the newly created database.
7. Click the **Import** tab.
8. Select the sanitised MyHome SQL export supplied with the project and import it. Use an export that matches this version of the source.
9. If the export predates the verification and publication features, apply `sql/MYHOME_COMPLETE_VERIFICATION.sql` followed by `sql/MYHOME_AUTO_PUBLISH.sql` to the local database.

### Step 5: Configure the Database Connection

Open `config/db.php` and set the database connection for your computer.

For a default local XAMPP installation, use the following database settings:

| Setting | Value |
|---|---|
| Database Host | localhost |
| Database Name | myhome_db |
| Database Username | root |
| Database Password | Empty by default |

Adjust these settings if your MySQL installation uses different credentials.

### Step 6: Configure Email Verification

MyHome uses PHPMailer and Gmail SMTP for email codes. If the PHP dependencies are missing, run `composer install` in the project directory to rebuild `vendor/` from `composer.lock`.

Set `MYHOME_SMTP_USER` to the sender Gmail address and `MYHOME_SMTP_PASSWORD` to its app password in the web server environment. For a local XAMPP installation, the mailer can also read `C:\xampp\myhome-smtp.ini`, outside `htdocs`, with the keys `smtp_user` and `smtp_password`. Keep the configuration values private.

### Step 7: Run the Website

Ensure Apache and MySQL are running in XAMPP.

Open the following URL in your browser:

```text
http://localhost/MyHomeWebsite/
```

The MyHome homepage should appear.

If the website uses root-relative paths, configure the local base path or Apache virtual host accordingly.

---

## 5. Test Accounts

The system supports three main user roles: Guest, Home Owner and Administrator.

| Role | Account | Email | Password | Main Functions |
|---|---|---|---|---|
| Guest | Sakuya | sfujinaga40@gmail.com | fujinaga1118 |Search accommodations, make reservations, manage bookings, submit reviews and save favourites. |
| Home Owner | Sion | sion52120@gmail.com | Sion_wish511 | Manage accommodations, reservations, promotions, sales performance and guest feedback. |
| Administrator | administrator | admin@example.com | Admin111~ | Review verification submissions and manage approvals. |

These are demonstration roles. The available accounts depend on the SQL data imported, and any demo credentials should be shared separately. Use the **Admin** link on the login page for the administrator account.

---

## 6. Testing the System

### 6.1 Guest Account Management

1. Open the homepage, select **Register**, and choose **Guest**.
2. Complete the form and enter the email OTP on **Verify Your Email**.
3. Log in and open **My Profile** to update your account details or profile picture.
4. Submit your IC during onboarding or from your profile. You can browse stays while the IC is under review. Checkout requires a verified IC.
5. To test password recovery, log out and select **Forgot password?** on the login page. Enter the reset code sent by email and set a new password.

### 6.2 Home Owner Account Management

1. Select **Register**, choose the owner role, and complete email OTP verification.
2. Log in and open the property owner workspace.
3. Submit your IC for **Identity Verification** and fill in your **Business Profile**.
4. Check the review status. If the Admin rejects a submission, open the feedback, correct the rejected information, and resubmit it for approval.

### 6.3 Accommodation Management

**Property owner**

1. Open **Accommodation** and select **Add accommodation**.
2. Choose **Hotel**, **Homestay**, or **Apartment**. Enter the address, photos, rental details, facilities, and room details where applicable.
3. Use **Save draft** to keep working on the listing or **Publish** to send it for approval.
4. In **Business Profile**, select the listing under **Property Evidence** and submit evidence for its current address.
5. After the Admin approves the owner’s IC, Business Profile, and evidence for that property, MyHome automatically publishes the listing submitted for publication and sends the owner an in-site notification.

**Guest**

1. On the homepage, choose a type of stay, a location in Sabah, check-in and check-out dates, and the number of guests. Select **Search**.
2. Refine the results and open a listing to view rates, photos, facilities, and reviews. If it has a 360° tour, open it from the listing.
3. Use **Compare Stays** to compare listings or select the heart icon to save a stay to **My Favourites**.

### 6.4 Booking Management

1. Search for a stay, open its details, and choose a room type where required.
2. Select **Book Now**, review the booking details, and enter the required guest information. The guest’s IC must be verified to complete checkout.
3. Review the rental charges, discounts, and any security deposit. Choose a payment method and complete the simulated payment within 15 minutes.
4. View the confirmation and receipt, then open **My Bookings** to track the stay. Use **Payments & Receipts** to see payment records.
5. On the scheduled dates and when the stay is eligible, use the check-in and check-out actions. For monthly rentals, MyHome uses move-in and move-out wording.

**Common stay statuses**

| Status | What it means |
|---|---|
| Pending | Waiting for an eligible stay action, such as check-in or check-out. |
| Confirmed | The guest has checked in or moved in. |
| Completed | The guest has checked out or moved out. |
| Cancelled | The reservation was cancelled. |
| No-show | The guest missed check-in. |

**Payment statuses in Payments & Receipts**

| Status | What it means |
|---|---|
| Pending | The guest can still complete the simulated payment. |
| Successful | The simulated payment was recorded as successful. |
| Failed | The payment failed or the payment window expired. |
| Refunded | A refund was recorded. |

Late check-out may affect the recorded deposit refund where the listing’s checkout policy applies.

### 6.5 Review and Rating Management

**Guest:**

1. Log in using a guest account.
2. Open a completed booking.
3. Select the review option.
4. Provide a star rating and written feedback.
5. Submit the review.

**Property owner**

1. Open **Reviews & Ratings** to read and reply to guest reviews.
2. Open **Feedback & Improvements** to view feedback by accommodation or time period.
3. Review the suggested improvements and update the progress of follow-up tasks.

### 6.6 Promotion Management

1. In the owner workspace, open **Promotions → Create promotion**.
2. Select one or more accommodations, enter a discount between 5% and 50%, and set the start date and duration. The offer applies to all room types for the selected accommodations.
3. Save the promotion. During the promotion period, check that an eligible listing shows its discounted rate in guest search or on the stay page.
4. Use **Manage promotions** to review existing offers or **Seasonal promotions** to join an event when participation is open.
5. Open **Business Growth** and review **Discount Performance · Sales Impact**.

MyHome applies the highest eligible discount when offers overlap.

### 6.7 Administrator Verification

1. Select **Admin** on the login page and sign in.
2. In **Verification Review**, choose **IC Verification**, **Business Profiles**, or **Property Evidence**, then open a pending submission.
3. Approve the submission or reject it with a reason. Check that the submitter can see the updated status and, if rejected, can correct and resubmit it.
4. To test publication, use an owner listing that was submitted through **Publish**. Approve the owner’s IC, Business Profile, and property evidence, then check that the listing becomes available and the owner receives a notification.

---

## 7. Testing Unique Features

| Feature | Testing Instructions |
|---|---|
| Hom | Open the MyHome assistant and try a stay recommendation or trip planning option. |
| 360° Virtual Tour | Open an accommodation with a virtual tour and select the virtual tour icon. |
| Discount Recommendations | Open **Promotions** and review the recommendations when eligible accommodation data is available. |
| Feedback Analytics | Open **Feedback & Improvements** and check the review categories and improvement tasks. |
| Sales Analytics | Open **Sales Analytics Dashboard**, select a reporting period, and review revenue and booking performance. |
| Currency Converter | Use **Choose display currency** and check that the prices shown on the homepage update. |
| Favourites | Select the heart icon and view saved accommodations. |
| Messaging | Start a conversation from a stay page, then open **Messages** in the guest or owner workspace. |
| Self Check-in and Check-out | Open an eligible booking and perform the relevant check-in or check-out action. |

---

## 8. Common Problems and Solutions

| Problem | Solution |
|---|---|
| Website cannot be opened | Ensure Apache is running and the project is located inside the XAMPP htdocs directory. |
| Database connection failed | Ensure MySQL is running and check the database name, username and password. |
| Table does not exist | Ensure the correct SQL database file has been imported completely. |
| Login failed | Check the account credentials, verification status and imported database records. |
| OTP email not received | Check SMTP credentials, internet connection, App Password and spam folder. |
| PHPMailer error | Check for `vendor/autoload.php` and the PHPMailer package. Run `composer install` locally to restore missing dependencies. |
| Accommodation images missing | Ensure the image and upload directories are included and the database image paths are correct. |
| CSS or JavaScript not loading | Check the project base URL and file paths, then refresh the browser. |
| Page not found | Check the project folder name, URL, Apache configuration and .htaccess rules. |
| No booking records displayed | Ensure the database contains the required demonstration records. |
| GitHub upload failed | Use GitHub Desktop to upload larger batches of files while preserving the folder structure. |

---

## 9. Security Features

The system incorporates security measures to protect user information and support secure account management.

- Password hashing.
- Email OTP verification.
- Identity verification.
- Role-based access control.
- Session management.
- Form input validation.
- Password recovery.
- Administrator approval.
- Account deactivation and reactivation.

Sensitive information such as real identity documents, database credentials, email passwords and private user records should not be uploaded to the public GitHub repository.

---

## 10. Closing, Restarting and Resetting

### Stop the Website

1. Close the browser.
2. Open the XAMPP Control Panel.
3. Stop Apache and MySQL.

### Restart the Website

1. Open XAMPP.
2. Start Apache and MySQL.
3. Open http://localhost/MyHomeWebsite/.

### Reset Demonstration Data

Back up the existing database before making changes.

Import the provided demonstration data into a local test database according to the accompanying instructions.

Do not reset or overwrite the live production database.

---

## 11. Online Version

The MyHome website is hosted using InfinityFree.

[Open the live MyHome website](https://myhome-sabah.ct.ws/)

The online version uses PHP and a MySQL database provided by the hosting platform.

Website updates can be uploaded through an FTP client or the hosting file manager. Database updates are managed separately through the hosting provider's phpMyAdmin interface.

GitHub is used for source code management and version control. Updating the GitHub repository does not automatically update the live website unless a deployment process has been configured.

---

## 12. Known Limitations

- Payment transactions are simulated and do not involve actual financial transactions.
- Email OTP delivery depends on SMTP configuration and internet connectivity.
- Virtual tours depend on the availability of valid virtual tour links.
- Accommodation information and availability depend on records maintained by home owners.
- Online performance may be affected by free hosting resource limitations.
- Demonstration records are intended for academic testing purposes.

---

## 13. Future Enhancements

- Integration with a real payment gateway.
- Development of a dedicated mobile application.
- Enhanced accommodation recommendation algorithms.
- Integration with additional travel and tourism services.
- Improved real-time notifications.
- Expanded accommodation coverage beyond Sabah.

---

## Disclaimer

MyHome was developed as part of the AMCS2194 Mini Project for academic and demonstration purposes.

Accounts, listings, and simulated transactions used in the demo illustrate the booking and verification workflows.

---

**MyHome**

*Make yourself at MyHome.*

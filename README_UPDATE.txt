CONCEP FIXTRACK - UPDATED PACKAGE

INSTALL / UPDATE
1. Extract this folder into your XAMPP htdocs folder, for example C:\\xampp\\htdocs\\FixTrack.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin and select the existing `fixtrack` database.
4. Import `database_upgrade.sql`. This adds the new columns and notifications table without dropping existing repair records.
5. Open the project in your browser and sign in using your existing accounts.
6. Make sure the `uploads` folder is writable by PHP. Uploaded issue photos are saved in uploads/issues.

NEW WORKFLOW
Client submits gadget, issue category, description, optional picture, and contact number.
Admin reviews the request, adds assessment, price and estimated duration, then sends a quotation.
Client approves or rejects. Scheduling is available only after approval.
Client chooses a future date/time, enters the address, and pins the house location on the OpenStreetMap-based map.
Admin can see the schedule, coordinates, address and contact number on the repair details page.
Notifications are stored per user and shown in Notifications.

MAP
The map uses Leaflet and OpenStreetMap tiles loaded from public CDN/tile services. An internet connection is required for map tiles. No Google Maps API key is needed.

DEFAULT ADMIN
If your database already has an admin account, keep using it. For a fresh database imported from database.sql, the existing default login is admin / admin123. Change this password after first login.

IMPORTANT
This package was updated from the supplied source files. Run database_upgrade.sql before testing. The project has not been connected to your local MySQL instance here, so complete the final end-to-end test in XAMPP.


REAL-TIME NOTIFICATIONS (ADMIN + CLIENT)
----------------------------------------
The navigation bar now includes a notification bell for both account roles.
The bell checks for new notifications every 7 seconds and shows a red unread
count. Opening the bell does not mark notifications read; only clicking a specific
unread notification marks that item read. The dropdown shows the latest 10 messages,
their date/time, and a link to the related repair request.

Admin notifications: a new client repair request, a client's quotation
approval/rejection, and a client's house-to-house schedule submission.
Client notifications: quotation/assessment sent by the admin and repair
status changes made by the admin.

DATABASE NOTE: Import database_upgrade.sql in phpMyAdmin if you have an
existing FixTrack database. It creates the notifications table (and applies
the other existing upgrade columns). For a fresh installation, import
database.sql as usual.


VISION UI REDESIGN (SIDEBAR + DASHBOARD)
----------------------------------------
New files: vision.css (design layer, loaded after style.css) and vision.js
(chart + gauge helpers). topnav.php now renders a left sidebar and a slim top
bar instead of the old horizontal nav; every page still includes it the same way.
dashboard.php shows stat cards, welcome card, completion gauge, request pipeline
ring, 12-month area chart, status bars, latest requests and recent activity.
No database changes. To go back to the old look, restore the previous topnav.php /
dashboard.php and remove the vision.css <link> lines.
The Plus Jakarta Sans font loads from Google Fonts when online (falls back to a
system font offline).


SECURITY / WORKFLOW PATCH (BAG O.zip)
-------------------------------------
- Client request form now requires a pin inside the restricted La Purisima Concepcion
  map area and stores latitude/longitude in repair_requests.
- Admin and client request details display the saved pin in an embedded Leaflet map.
- The map is centered at La Purisima Concepcion (10.3843, 124.9976) and uses a
  restricted local bounding area. This is a rectangular service-area guard, not an
  official cadastral barangay polygon.
- Client quotation rejection now sets quotation_status='rejected' and locks the
  request. Admin quotation submission and status updates use a database row lock
  and reject attempts when the quotation is rejected. The client cannot accept or
  schedule a rejected quotation.
- The notification bell no longer marks everything read when opened. Only the
  notification the user clicks is marked read. Unread dots are red and read dots
  are green.
- Login and registration use a minimal spinner / three-dot loader for about three
  seconds. Duplicate submissions are prevented.
- Dashboard styling uses a softer charcoal theme. Service scheduling includes
  compact 12-hour hour and separate AM/PM dropdowns; date input uses the browser's
  native calendar control.

TESTING LIMITATION
------------------
PHP and JavaScript syntax checks were run on the modified files. A live end-to-end
test against MySQL, a browser session, and real mobile devices was not possible in
this packaging environment. Import database_upgrade.sql for an existing database,
then test the workflows locally in XAMPP. Leaflet map tiles require internet access.


APPOINTMENT TIME INPUT + ADMIN BOOKING MANAGEMENT
-------------------------------------------------
- Client appointment scheduling now provides suggested 30-minute times plus a manual time input that accepts any minute (for example 4:15 PM or 4:22 PM).
- Manual time entry is not restricted to 30-minute increments.
- The Client page checks confirmed bookings for the selected exact date and time using booking_availability.php.
- The Admin can confirm, reject, and reschedule a requested appointment from the repair details page.
- Only appointments with schedule_status='confirmed' reserve a date/time. Requested, rejected/cancelled, and completed appointments do not reserve the slot.
- The same time on a different date is allowed. The exact same date and time cannot be confirmed twice.
- Admin confirmation/rescheduling uses a MySQL named lock plus a transaction and a server-side duplicate check to prevent simultaneous double confirmation.
- Appointment dates and times are validated in the Asia/Manila timezone.
- No database schema changes are required for this scheduling enhancement. Existing service_date, service_time, and schedule_status columns are reused.

After copying the updated project into htdocs, use the existing fixtrack database. No database re-import is needed for this appointment scheduling update.

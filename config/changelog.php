<?php

/*
| Release notes shown on the "What's New" page. Newest first: the first entry is the current version.
| Add a release at the top whenever an update goes live. Types: new, improved, fixed.
*/

return [
    [
        'version' => '1.8.0',
        'date' => '2026-12-16',
        'title' => 'Phone & tablet',
        'changes' => [
            ['improved', 'Lists on phones and tablets show each row as a card with labelled fields (quote, client, dates, total…) instead of a squeezed table. Tablets show two cards per row.'],
            ['improved', 'Search boxes and filters take the full width on phones, and the quotation status / date filters open full width.'],
            ['improved', 'Report and payment tabs scroll sideways on phones, and the current tab is brought into view.'],
            ['improved', 'Summary figures sit two per row on phones; charts keep readable labels and scroll sideways.'],
            ['improved', 'Shorter top bar on phones (current page only), smaller page padding and titles.'],
            ['improved', 'Dispatch & return schedule rows on the dashboard keep the client name readable on phones.'],
            ['improved', 'What\'s New: release headers stack neatly on phones; the version list is hidden on small screens.'],
            ['fixed', 'Quotation page and New Quotation form no longer run off the right edge of the screen on phones.'],
            ['fixed', 'Quote numbers no longer break into one character per line on narrow screens.'],
        ],
    ],
    [
        'version' => '1.7.0',
        'date' => '2026-12-16',
        'title' => 'Login logs & rate limits',
        'changes' => [
            ['new', 'Login Logs (System → Login Logs): every sign-in, failed attempt, lockout and sign-out, with the IP address and device (e.g. "Chrome on Windows").'],
            ['new', 'Filters by event, user, email / IP and dates, "Problems only", and CSV export.'],
            ['new', 'Last-24-hours summary and a "Watch these addresses" list of IPs with repeated failed attempts.'],
            ['new', 'Recent sign-ins on each user\'s page, and "Your recent sign-ins" on My Profile so people can spot a login that wasn\'t them.'],
            ['new', 'Rate limits for every signed-in user: page views, saves, CSV exports and password changes, with a clear "please wait" page.'],
            ['improved', 'Login limits can be changed in one place (config/security.php).'],
            ['improved', 'Sign-ins by a "Remember me" cookie are logged and update the last-login time.'],
            ['improved', 'Login logs older than a year are deleted automatically.'],
            ['fixed', 'Signing in now works however the email is capitalised (e.g. Admin@Gmail.com).'],
        ],
    ],
    [
        'version' => '1.6.0',
        'date' => '2026-12-16',
        'title' => 'Users & roles',
        'changes' => [
            ['new', 'Users page (System → Users): add staff accounts, edit them, reset passwords, and activate or deactivate them.'],
            ['new', 'Three roles. Admin: everything. Staff: all office work but not users or settings. Warehouse: dashboard, availability, bed locations, view bookings and record dispatches / returns.'],
            ['new', '"Generate password" creates a strong password to give to a new user.'],
            ['new', 'Each user\'s page shows their last login and how many quotes, bookings, dispatches and payments they handled.'],
            ['improved', 'The menu and buttons only show what your role can use; the server also blocks anything outside your role.'],
            ['improved', 'Warehouse users do not see revenue, payments or prices on the dashboard.'],
            ['improved', 'Resetting a password, deactivating someone or changing their role signs them out of every device.'],
            ['improved', 'You cannot remove your own admin access, and the last active admin cannot be removed.'],
            ['improved', 'User changes are recorded in the security log.'],
        ],
    ],
    [
        'version' => '1.5.0',
        'date' => '2026-12-16',
        'title' => 'Reports',
        'changes' => [
            ['new', 'Reports section with five reports: Sales, Collections, Receivables Aging, Bed Utilization and Client Summary.'],
            ['new', 'Every report can be filtered by period (this month, last month, quarter, year, last 12 months or custom dates) and by client.'],
            ['new', 'Export any report to CSV (opens in Excel) and print it in a clean landscape layout with the IKF header.'],
            ['new', 'Receivables Aging groups unpaid balances into Not yet due, 1–30, 31–60, 61–90 and over 90 days late.'],
            ['new', 'Bed Utilization shows how many bed-days each bed type was rented out of what was available.'],
            ['new', 'This "What\'s New" page, with the version number shown at the bottom of every page.'],
            ['improved', 'Charts with many bars (e.g. every day of a month) show fewer labels so they stay readable.'],
            ['improved', 'Report exports are recorded in the security log (who exported what, and when).'],
        ],
    ],
    [
        'version' => '1.4.0',
        'date' => '2026-12-16',
        'title' => 'IKF branding & security',
        'changes' => [
            ['new', 'IKF logo and red brand colours across the app, the login page and printed quotations.'],
            ['new', 'Footer with the IKF name and the CodeWorks Solution credit.'],
            ['improved', 'Security headers that block the app from being embedded on other sites or loading outside scripts.'],
            ['improved', 'Login is limited per account and per network address to stop password guessing; failed and locked logins are logged.'],
            ['improved', 'Deactivated accounts are signed out straight away.'],
            ['improved', 'The system is hidden from Google and other search engines.'],
            ['improved', 'Forms can no longer be sent twice by double-clicking Save.'],
            ['fixed', 'The "Sent" status badge turned red with the new colours; it is blue again.'],
        ],
    ],
    [
        'version' => '1.3.0',
        'date' => '2026-12-15',
        'title' => 'Balances & payments',
        'changes' => [
            ['new', 'Record payments against accepted bookings (cash, bank transfer, check, GCash, card) with an optional receipt or deposit slip.'],
            ['new', 'Every client has a credit term, 30 days by default. Accepted bookings get a due date and show Paid, Partly paid, Unpaid or Overdue.'],
            ['new', 'Balances & Payments page: outstanding, overdue and fully paid bookings, and all payments received.'],
            ['new', 'Client balance on the client list and client page; reminders for payments coming due or overdue.'],
            ['new', 'Receivables and overdue payments on the dashboard.'],
            ['improved', 'Lists, search, the dashboard and notifications stay fast with a million bookings.'],
            ['fixed', 'The sidebar no longer stretches down the whole page on long pages.'],
            ['fixed', 'The Balances & Payments page title showed "&amp;" instead of "&".'],
        ],
    ],
    [
        'version' => '1.2.0',
        'date' => '2026-12-15',
        'title' => 'Bed Locations',
        'changes' => [
            ['new', 'Bed Locations shows where every bed is: in which warehouse, or at which hotel.'],
            ['new', 'For each hotel: the beds there, how many days they have been parked and how many days are left or overdue.'],
            ['new', 'Search, an overdue filter and sorting by most overdue, longest parked, most beds or name.'],
            ['fixed', 'The bookings table at hotels was cut off on smaller screens.'],
            ['fixed', 'Wording: "1 day" instead of "1 days".'],
        ],
    ],
    [
        'version' => '1.1.0',
        'date' => '2026-12-15',
        'title' => 'Tracking, dashboard & notifications',
        'changes' => [
            ['new', 'Warehouses, and dispatch / return of beds per booking, including damaged and lost beds.'],
            ['new', 'Dashboard with revenue, beds out, utilization, win rate, upcoming dispatches and returns, and charts.'],
            ['new', 'Notifications for upcoming dispatches, returns and expiring quotes, configurable in Settings.'],
            ['new', 'Dark mode, a full-width layout option, sidebar submenus and a profile page.'],
            ['improved', 'Every list has page numbers, rows per page and jump-to-page.'],
        ],
    ],
    [
        'version' => '1.0.0',
        'date' => '2026-12-15',
        'title' => 'First release',
        'changes' => [
            ['new', 'Bed products with stock, repair count and buffer days between rentals.'],
            ['new', 'Clients with several addresses, pricing tiers with their own colours, and special prices per client.'],
            ['new', 'Add-ons and fees.'],
            ['new', 'Quotations with revisions, history, printing, and PO / SO numbers required when accepting.'],
            ['new', 'Availability calendar per bed type, with warnings when a booking would overbook.'],
        ],
    ],
];

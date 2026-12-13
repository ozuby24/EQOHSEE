@extends('hukum.tata', [
  'lang'    => 'en',
  'judul'   => 'Privacy Policy',
  'tanggal' => 'Effective 30 November 2026',
  'ringkas' => 'How EQOHSEE collects, uses and protects data in its mining HSE and occupational safety application.',
  'alih'    => 'Versi Bahasa Indonesia: <a href="/kebijakan-privasi">Kebijakan Privasi</a>',
  'kaki'    => 'Mining HSE and occupational safety management',
])

@section('isi')

<p>This policy explains how <strong>EQOHSEE</strong> (the web application at
<code>eqohsee.id</code> and the Android application
<code>id.eqohsee.eqohsee</code>) collects, uses, stores and protects personal
data.</p>

<div class="kotak">
  <p><strong>Who is responsible for your data</strong></p>
  <p>EQOHSEE is used by mining companies to manage their own workforce data. In
  almost every case, <strong>the company you work for is the Data
  Controller</strong>: it decides what is collected and how long it is kept.
  EQOHSEE acts as a <strong>Data Processor</strong>: we process that data on
  their instructions, not for our own purposes.</p>
  <p>So if you are a worker and want to see, correct or delete your data, that
  request goes <strong>to your company</strong> (usually HR or the HSE
  department), not to us. We are not authorised to delete a company's records
  at an individual's request.</p>
</div>

<h2>1. Data we collect</h2>

<p>The list below is the actual one, compiled from what the application really
stores, not a generic list.</p>

<table>
  <tr><th>Category</th><th>Contents</th><th>Source</th></tr>
  <tr>
    <td>Account</td>
    <td>Name, email address, hashed password, job title, company, access role</td>
    <td>Entered at account creation</td>
  </tr>
  <tr>
    <td>Worker records</td>
    <td>Name, national ID number, employee number, position, competencies,
        certificate and permit expiry dates, and tax ID (NPWP) and tax status
        (PTKP) where the company uses the payroll module</td>
    <td>Entered by company HR/HSE</td>
  </tr>
  <tr>
    <td><strong>Precise location</strong></td>
    <td>Latitude and longitude of each attendance scan, distance to the work
        area boundary, and whether the scan happened inside it</td>
    <td>Field attendance terminals</td>
  </tr>
  <tr>
    <td><strong>Photographs of people</strong></td>
    <td>Selfie captured at clock-in or clock-out</td>
    <td>Attendance terminal or app</td>
  </tr>
  <tr>
    <td><strong>Biometric reference</strong></td>
    <td>An enrolment reference number for the fingerprint registered on the
        attendance terminal. <em>The fingerprint template itself is not stored
        in EQOHSEE</em>; it stays inside the terminal.</td>
    <td>Attendance terminal</td>
  </tr>
  <tr>
    <td><strong>Health data</strong></td>
    <td>Medical check-up (MCU) submissions and their status, together with any
        attached documents</td>
    <td>Uploaded by company or clinic</td>
  </tr>
  <tr>
    <td>Attendance and working time</td>
    <td>Roster schedules, clock-in and clock-out times, lateness, leave,
        overtime, and the payroll calculations derived from them</td>
    <td>Attendance terminals and HR entry</td>
  </tr>
  <tr>
    <td><strong>Hazard report location</strong></td>
    <td>Coordinates and their estimated accuracy, attached to a hazard report you
        create in field mode, only if you allow location access</td>
    <td>Your device, while creating a report</td>
  </tr>
  <tr>
    <td>Finding and pre-start check photos</td>
    <td>Photos you take or choose yourself for hazard reports, repair evidence
        and equipment pre-start checks (P2H)</td>
    <td>Your device camera or gallery</td>
  </tr>
  <tr>
    <td>Uploaded documents</td>
    <td>Hazard reports, inspection results, audit evidence, work permits,
        procedures, and attached photographs</td>
    <td>Uploaded by users</td>
  </tr>
  <tr>
    <td>Technical records</td>
    <td>IP address, browser or device type, sign-in times, and an audit trail
        of actions on sensitive records</td>
    <td>Recorded automatically</td>
  </tr>
</table>

<div class="kotak">
  <p><strong>Specific personal data</strong></p>
  <p>Under Indonesian Law No. 27 of 2022 on Personal Data Protection,
  <strong>health data and biometric data are classified as specific personal
  data</strong> and require stricter protection than ordinary data. In EQOHSEE
  both are visible only to roles that genuinely need them, and each access is
  logged.</p>
</div>

<p><strong>Site visitor count.</strong> The visitor figure shown on the sign-in
page is counted anonymously: the server stores a single number per day, with no
IP address, browser type, or identifier of any kind. So that one browser is not
counted twice on the same day, your browser keeps a functional cookie,
<code>eq_kunjungan</code>, which holds only the visit date and expires within two
days.</p>

<h2>2. How data is used</h2>

<ul>
  <li>Creating and managing accounts and their access rights</li>
  <li>Running the modules a company uses: hazard reporting, inspections, SMKP
      audits, work permits, rosters, attendance, leave, overtime and payroll</li>
  <li>Confirming a worker is fit and eligible before entering a work area:
      valid competencies, valid medical check-up, complete permits</li>
  <li>Verifying that attendance happened at the right place at the right time</li>
  <li>Meeting statutory reporting obligations to the relevant authorities</li>
  <li>Keeping the system secure and investigating misuse</li>
  <li>Diagnosing technical faults</li>
</ul>

<p><strong>We do not sell personal data, and we do not use the data you enter into
the modules for advertising or marketing of any kind.</strong> Ads shown on free-plan
accounts are described in section 6a.</p>

<h2>3. Legal basis</h2>

<p>Processing rests on compliance with mining-safety legal obligations, on
performance of the employment relationship between a worker and their company,
and, for specific personal data such as health and biometric data, on
<strong>consent that the company must obtain from the worker concerned</strong>.</p>

<h2>4. Location tracking and attendance selfies</h2>

<p>We set this out separately because it is the part people whose data is
recorded most often do not realise.</p>

<p>Each time a worker clocks in or out at a field terminal, EQOHSEE stores the
coordinates of that event, the distance to the work-area boundary and, where
the terminal captures one, a selfie. There is one purpose: confirming that
attendance was performed by that person at their work location, rather than
delegated to someone else.</p>

<p>This recording happens <strong>only at the moment of the attendance
scan</strong>. EQOHSEE does not track anyone's position continuously.</p>

<p><strong>Location on hazard reports.</strong> When you create a hazard report
in field mode, the app asks for the device location so that supervisors know
exactly where the finding is. Location is read <strong>only while you have the
report screen open</strong>, never in the background, and is stored only as part
of that report. You may refuse: the report can still be sent with a typed
location name.</p>

<h2>4a. Android app permissions</h2>

<table>
  <tr><th>Permission</th><th>Purpose</th></tr>
  <tr>
    <td>Internet and network state</td>
    <td>Opening EQOHSEE and detecting when signal returns so pending reports can
        be sent</td>
  </tr>
  <tr>
    <td>Location (while the app is in use)</td>
    <td>Coordinates of hazard reports, as described above. The app does not
        request background location.</td>
  </tr>
  <tr>
    <td>Biometric (optional)</td>
    <td>Locking the app with your fingerprint or device screen lock if you turn
        it on. Matching is performed by Android; <em>fingerprint data never
        reaches EQOHSEE</em>.</td>
  </tr>
</table>

<p>The app <strong>does not request camera or photo-library permissions</strong>.
When you tap the camera button, the photo is taken by your device's camera app
and only the photos you choose are sent.</p>

<p><strong>Data on your device.</strong> So that it keeps working without signal,
report drafts, unsent reports with their photos, and copies of field-mode screens
are stored temporarily on the device. Reports are removed from the device once
they reach the server; screen copies are removed when you sign out.</p>

<h2>5. Storage and security</h2>

<ul>
  <li>All traffic runs over HTTPS</li>
  <li>Passwords are stored hashed, never as plain text</li>
  <li>Each company's data is isolated at the database level; one company cannot
      read another's data</li>
  <li>Access is restricted by role, and actions on sensitive records are logged</li>
  <li>Two-factor authentication is available for accounts</li>
  <li>Data is stored on servers located in Indonesia</li>
</ul>

<p>Even so, no electronic system can be guaranteed completely secure.</p>

<h2>6. Data sharing</h2>

<p>Data is shared only with:</p>

<ul>
  <li><strong>The company that owns the data</strong> and the users it grants access to</li>
  <li><strong>Infrastructure providers</strong> running servers, storage and email
      delivery, limited to what is needed to operate the service</li>
  <li><strong>Authorities</strong>, where required by law or a valid official request</li>
</ul>

<p>We do not share data with third parties for commercial purposes.</p>

<h2>6a. Advertising and third-party cookies</h2>

@php($mtPublik = \App\Support\Iklan\Jaringan::multitagDi('publik'))
@php($mtApl = \App\Support\Iklan\Jaringan::multitagDi('aplikasi'))
<p>Free-plan accounts (Bronze workspaces on EQOHSEE Cloud and accounts in the demo
company) and the <a href="/panduan">Panduan</a> articles for visitors who are not
signed in may show ads. <strong>Paid plans, trials and customer company accounts
never show ads.</strong> Ads never appear on sign-in, payment, print or
data-entry pages, and never on {{ $mtPublik ? '' : 'the Panduan index or ' }}the About, Contact,
Editorial policy and Terms of service pages. Ads inside Panduan articles are
labelled "Iklan" (Indonesian for "Ad") and kept apart from the article text.</p>

@if($mtPublik || $mtApl)
<p>Monetag Multitag is switched on. Monetag ads may appear on
{{ collect([$mtPublik ? 'the home page, the Panduan index, and Panduan articles that carry no Google AdSense unit' : null, $mtApl ? 'ad-eligible pages of free-plan accounts' : null])->filter()->implode(' and on ') }}.
Sign-in, registration, pricing, payment, print and data-entry pages and the About, Contact,
Editorial policy and Terms of service pages never show them.</p>
@endif

@if(\App\Support\Aplikasi\Unduhan::gerbang()['aktif'])
<p>The <a href="/aplikasi">Android app download page</a> shows a short Monetag
sponsor screen before the app file opens, for visitors who are not signed in and for
free-plan accounts. That page carries no Google AdSense, and the sponsor link is
optional.</p>
@endif

<ul>
  <li><strong>Google AdSense.</strong> Third-party vendors, including Google, use
      cookies to serve ads based on your prior visits to this website or other
      websites. Google's use of advertising cookies enables it and its partners to
      serve ads based on those visits. You may opt out of personalised advertising
      in <a href="https://adssettings.google.com" rel="noopener">Google Ads Settings</a>,
      or opt out of third-party vendors' cookies at
      <a href="https://www.aboutads.info/choices" rel="noopener">aboutads.info</a>.
      How Google uses data is explained at
      <a href="https://policies.google.com/technologies/partner-sites" rel="noopener">policies.google.com/technologies/partner-sites</a>.</li>
@if($mtPublik || $mtApl)
  <li><strong>Monetag.</strong> This third-party ad network serves ads through a single
      script: ads that open in a new tab or window when you click the page, ad messages
      inside the page and, if you allow it in your browser, notifications. Monetag and its
      partners may use cookies and receive your IP address, browser type and the address
      of the page you open. You can refuse or withdraw the notification permission at any
      time in your browser's site settings, and opt out of third-party cookies at
      <a href="https://www.aboutads.info/choices" rel="noopener">aboutads.info</a>.
      Data that Monetag receives is governed by Monetag's own privacy policy.</li>
@endif
  <li><strong>Sponsored items.</strong> Cards labelled "Sponsor" open the
      advertiser's site in a new tab only when you click them; from then on that
      site's privacy policy applies. We only count clicks per day, without recording
      who clicked.</li>
</ul>

<p>Ad networks receive technical visit data (the page address, browser type and
advertising cookies), never the data you enter into the modules. Search-result
pages do not show ads, so the names of people being searched for are not passed
on with the page address.</p>

<h2>7. Retention</h2>

<p>Retention periods are set by the company that owns the data and by applicable
regulation. Some safety and employment records must be kept for years after
employment ends, and therefore cannot be deleted on an individual request.</p>

<h2>8. Your rights</h2>

<p>Under Law No. 27 of 2022 you may request an explanation of the processing,
obtain a copy of your data, correct inaccuracies, withdraw consent, object to
processing, and request erasure so far as this does not conflict with retention
obligations.</p>

<p><strong>How to exercise them:</strong></p>

<ul>
  <li><strong>If you are a worker</strong>, contact your company's HR or HSE
      department. They are the Data Controller and the decision is theirs.</li>
  <li><strong>If you registered your own account</strong>, contact us at the
      address in section 11.</li>
</ul>

<h2>9. Account deletion</h2>

<p>You can delete your account yourself inside the app: <strong>Profile →
Account &amp; password → Delete account</strong>. Without the app, you may request
deletion of your account and the personal data attached to it on the page
<a href="/delete-account">eqohsee.id/delete-account</a>, via the address in
section 11, or through your company administrator. Requests are processed within
30 days once the requester's identity is confirmed.</p>

<p>Records that must be retained by law (such as workplace accident records,
medical check-ups and employment documents) are kept until their statutory
retention period ends, even after the account is deleted.</p>

<h2>10. Children</h2>

<p>EQOHSEE is a workplace application for the mining industry and is not directed
at children. We do not knowingly collect children's data. Minimum working age in
this sector is governed by applicable labour regulation.</p>

<h2>11. Contact us</h2>

<p>For questions about this policy, data deletion requests, or to report a
suspected data breach:</p>

<div class="kotak">
  <p><strong>EQOHSEE</strong></p>
  <p>Email: <a href="mailto:{{ $surel }}">{{ $surel }}</a><br>
  Website: <a href="https://eqohsee.id">eqohsee.id</a></p>
</div>

<h2>12. Changes to this policy</h2>

<p>This policy may be updated. Changes are published on this page with a new
effective date. Significant changes are notified to client companies before they
take effect.</p>

@endsection

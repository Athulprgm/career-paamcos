@extends('legal.layout')

@section('title', 'Mobile App Privacy Policy')
@section('meta_description', 'Privacy Policy for the ' . $societyName . ' Field Agent mobile application (Android and iOS).')
@section('badge', 'Mobile Application (Android & iOS)')
@section('heading', 'Mobile App Privacy Policy')
@section('summary', 'This Privacy Policy explains how the ' . $societyShortName . ' Field Agent Mobile Application operated by ' . $societyName . ' collects, uses, stores, protects, and deletes information on Android and iOS devices.')

@section('toc')
    <a href="#scope" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">1. App Scope</a>
    <a href="#data-collected" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">2. Data Collected</a>
    <a href="#permissions" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">3. Device Permissions</a>
    <a href="#not-collected" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">4. Data We Do Not Collect</a>
    <a href="#how-we-use" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">5. How We Use Data</a>
    <a href="#third-party" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">6. Third-Party Services</a>
    <a href="#security" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">7. Security &amp; Storage</a>
    <a href="#deletion" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">8. Retention &amp; Deletion</a>
    <a href="#children" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">9. Children&rsquo;s Privacy</a>
    <a href="#updates" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">10. Policy Updates</a>
    <a href="#contact" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">11. Contact &amp; Grievance</a>
@endsection

@section('content')
    <section id="scope" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">1. App Scope &amp; Eligibility</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            The <strong>{{ $societyShortName }} Field Agent Mobile Application</strong> (referred to below as the &ldquo;App&rdquo;) is a dedicated operational tool provided by <strong>{{ $societyName }}</strong> exclusively for registered and verified field agents and Pigmi collection agents. Public self-registration is not offered inside the App.
        </p>
        <p class="mt-3 text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            For information about our browser-based administrative, branch, staff, and agent web portals, please review our separate
            <a href="{{ route('privacy-policy.software') }}" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">Software Privacy Policy</a>.
        </p>
    </section>

    <section id="data-collected" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-4">2. Data Collected Through the Mobile App</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Agent Account &amp; Profile</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Agent ID / Member Code, full name, email address, mobile number, mailing address, operating locality, profile photo (when uploaded via change request), and account credentials used to authenticate against our API (<code class="px-1 py-0.5 rounded bg-gray-200/70 dark:bg-white/10 text-[11px]">/api/v1/agent</code>).
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Customers, Leads &amp; Collections</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Information you enter during authorized field work, including leads, Pigmi customer details (name, customer number, mobile, email, date of birth, address, PIN code), deposit/Pigmi collections, downline recruitments, share purchase requests, and remarks.
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Payment Screenshots &amp; OCR Metadata</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Payment methods (Cash, UPI, UPI QR), UTR reference numbers, transaction dates/times, uploaded payment proof images (<code class="px-1 py-0.5 rounded bg-gray-200/70 dark:bg-white/10 text-[11px]">jpg/png/webp</code>), and optional receipt OCR capture data (raw extracted values, agent corrections, and validation warnings).
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Device, Tokens &amp; Support Messages</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Firebase Cloud Messaging (FCM) device token (with SHA-256 hash), platform type (<code class="px-1 py-0.5 rounded bg-gray-200/70 dark:bg-white/10 text-[11px]">android</code> / <code class="px-1 py-0.5 rounded bg-gray-200/70 dark:bg-white/10 text-[11px]">ios</code>), optional device name, authentication Bearer token, notification read timestamps, and Help &amp; Support ticket conversations.
                </p>
            </div>
        </div>
    </section>

    <section id="permissions" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">3. Device Permissions We Request</h2>
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
            <table class="w-full text-left text-xs sm:text-sm">
                <thead class="bg-gray-50 dark:bg-[#16211B] text-gray-700 dark:text-gray-200 font-semibold border-b border-gray-200 dark:border-white/10">
                    <tr>
                        <th class="px-4 py-3">Permission</th>
                        <th class="px-4 py-3">Why It Is Used</th>
                        <th class="px-4 py-3">Required?</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/10 text-gray-600 dark:text-gray-300">
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">Camera &amp; Photo Library</td>
                        <td class="px-4 py-3">Only when you choose to capture or upload a payment proof screenshot (including OCR scan) or submit a profile photo change request.</td>
                        <td class="px-4 py-3">Optional</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">Notifications</td>
                        <td class="px-4 py-3">To deliver real-time push alerts about collection verifications, commission updates, promotions, notices, and support replies.</td>
                        <td class="px-4 py-3">Optional</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">Internet / Network Access</td>
                        <td class="px-4 py-3">To authenticate securely and synchronize authorized records, receipts, and notifications with the Society&rsquo;s backend server.</td>
                        <td class="px-4 py-3">Required</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section id="not-collected" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">4. Data We Do Not Collect</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-3">
            The App strictly minimizes data collection and does <strong>not</strong> access or collect any of the following:
        </p>
        <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm text-gray-600 dark:text-gray-300">
            <li class="flex items-center gap-2 rounded-lg bg-gray-50 dark:bg-[#16211B] border border-gray-200/70 dark:border-white/10 px-3.5 py-2">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400 shrink-0"></span>
                <span>No background GPS or continuous location tracking</span>
            </li>
            <li class="flex items-center gap-2 rounded-lg bg-gray-50 dark:bg-[#16211B] border border-gray-200/70 dark:border-white/10 px-3.5 py-2">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400 shrink-0"></span>
                <span>No contacts or phonebook reading</span>
            </li>
            <li class="flex items-center gap-2 rounded-lg bg-gray-50 dark:bg-[#16211B] border border-gray-200/70 dark:border-white/10 px-3.5 py-2">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400 shrink-0"></span>
                <span>No SMS, call logs, or microphone recording</span>
            </li>
            <li class="flex items-center gap-2 rounded-lg bg-gray-50 dark:bg-[#16211B] border border-gray-200/70 dark:border-white/10 px-3.5 py-2">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400 shrink-0"></span>
                <span>No advertising SDKs or sale of personal data</span>
            </li>
        </ul>
    </section>

    <section id="how-we-use" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">5. How We Use App Data</h2>
        <ul class="flex flex-col gap-2.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed list-disc pl-5">
            <li>To authenticate field agents, enforce role/module access (including dedicated Pigmi-only collection mode), and secure API requests.</li>
            <li>To submit, verify, and track Pigmi collections, deposit installments, leads, downlines, share transactions, commissions, and career targets.</li>
            <li>To generate downloadable/shareable PDF receipts, invoices, and share certificates via signed temporary links, and send receipt emails when requested.</li>
            <li>To deliver operational push notifications and respond to Help &amp; Support tickets and profile change requests.</li>
            <li>To verify payment screenshots accurately (including optional OCR correction tracking) and prevent duplicate or fraudulent submissions.</li>
        </ul>
    </section>

    <section id="third-party" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">6. Third-Party Services</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-3">
            The App relies on limited third-party service providers solely to deliver core functionality:
        </p>
        <ul class="flex flex-col gap-2.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed list-disc pl-5">
            <li>
                <strong>Google Firebase Cloud Messaging (FCM):</strong> Processes registered device tokens and notification payloads solely to deliver push notifications to your device. Review Google&rsquo;s policy at
                <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer" class="font-medium text-emerald-700 dark:text-emerald-400 hover:underline">policies.google.com/privacy</a>.
            </li>
            <li><strong>Email Delivery Infrastructure:</strong> Used to send password reset links, account notifications, and requested transaction receipts.</li>
            <li><strong>Backend Hosting &amp; Storage:</strong> Secured server infrastructure hosting the Society&rsquo;s database, uploaded receipts, and evidence files.</li>
        </ul>
    </section>

    <section id="security" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">7. Security &amp; Data Protection</h2>
        <ul class="flex flex-col gap-2.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed list-disc pl-5">
            <li><strong>Encryption in Transit:</strong> All API traffic between the App and our backend ({{ $portalDomain }}) is encrypted over HTTPS/TLS in production.</li>
            <li><strong>Token-Based Authentication:</strong> Sessions use revocable Laravel Sanctum Bearer tokens. Logging out revokes the active session token, and FCM device tokens can be unregistered immediately.</li>
            <li><strong>Password &amp; Credential Protection:</strong> Primary login passwords are stored as secure hashes. Where restricted administrative recovery credentials are stored for authorized Super Admin support, they are encrypted at rest and never exposed publicly.</li>
            <li><strong>Signed Document Links:</strong> Receipts, share certificates, and payment evidence images accessed inside the App or WebView use cryptographically signed temporary URLs.</li>
        </ul>
    </section>

    <section id="deletion" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">8. Data Retention &amp; Account / Data Deletion</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-3">
            We retain App account and operational records while your agent account remains active and as required by applicable financial, tax, audit, and co-operative society regulations.
        </p>
        <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4 text-sm text-gray-700 dark:text-gray-200 leading-relaxed">
            <h3 class="font-semibold text-gray-900 dark:text-white mb-2">How to Request Account or Data Deletion</h3>
            <ol class="flex flex-col gap-1.5 list-decimal pl-5 text-xs sm:text-sm text-gray-600 dark:text-gray-300">
                <li>Submit a request directly from inside the App using <strong>Help &amp; Support</strong>, or email <a href="mailto:{{ $contactEmail }}?subject=Mobile%20App%20Account%20%2F%20Data%20Deletion%20Request" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">{{ $contactEmail }}</a>.</li>
                <li>Include your full name, registered email address, and Agent ID / Member Code so Central Administration can verify your identity.</li>
                <li>Upon verification, we revoke active API tokens, remove registered FCM push tokens, deactivate app access, and delete eligible personal data—while retaining audited financial, deposit, Pigmi collection, share, and commission records only where required by law.</li>
            </ol>
        </div>
    </section>

    <section id="children" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">9. Children&rsquo;s Privacy</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            The App is intended solely for authorized adult field agents (aged 18 and older) and is not directed at children under 13 or 18. We do not knowingly collect personal information from children through the App.
        </p>
    </section>

    <section id="updates" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">10. Changes to This Policy</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            We may revise this Mobile App Privacy Policy from time to time to reflect app updates, new features, or regulatory guidance. Updated versions will be published at this URL with the revised &ldquo;Last Updated&rdquo; date.
        </p>
    </section>

    <section id="contact" class="scroll-mt-24 rounded-2xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/50 p-6 sm:p-7">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-2">11. Contact &amp; Grievance Redressal</h2>
        <p class="text-sm text-gray-700 dark:text-gray-200 leading-relaxed mb-4">
            For questions regarding the Mobile App Privacy Policy, device permissions, push notifications, or data deletion requests, please contact:
        </p>
        <div class="flex flex-col gap-1.5 text-sm text-gray-800 dark:text-gray-100">
            <p><span class="font-semibold">Organization:</span> {{ $societyName }}</p>
            @if($societyRegistrationNumber)
                <p><span class="font-semibold">Registration No.:</span> {{ $societyRegistrationNumber }}</p>
            @endif
            <p>
                <span class="font-semibold">Email:</span>
                <a href="mailto:{{ $contactEmail }}" class="text-emerald-700 dark:text-emerald-400 font-medium hover:underline">{{ $contactEmail }}</a>
            </p>
            @if($societyPhone)
                <p><span class="font-semibold">Phone:</span> {{ $societyPhone }}</p>
            @endif
            @if($societyAddress)
                <p><span class="font-semibold">Address:</span> {{ $societyAddress }}</p>
            @endif
        </div>
    </section>
@endsection

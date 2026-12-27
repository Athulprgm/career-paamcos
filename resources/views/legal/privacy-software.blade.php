@extends('legal.layout')

@section('title', 'Software Privacy Policy')
@section('meta_description', 'Privacy Policy for the ' . $societyName . ' web management software, branch portals, and agent web portal.')
@section('badge', 'Web Software & Portal')
@section('heading', 'Software Privacy Policy')
@section('summary', 'This Privacy Policy explains how ' . $societyName . ' (' . $societyShortName . ') collects, uses, stores, protects, and shares information across our web-based MultiCred management software, including the Super Admin Portal, Branch Portals, Staff Workspace, and Common Agent Web Portal.')

@section('toc')
    <a href="#scope" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">1. Scope &amp; Applicability</a>
    <a href="#information-collected" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">2. Information We Collect</a>
    <a href="#how-we-use" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">3. How We Use Data</a>
    <a href="#cookies" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">4. Cookies &amp; Local Storage</a>
    <a href="#sharing" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">5. Data Sharing &amp; Access</a>
    <a href="#security" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">6. Security Safeguards</a>
    <a href="#retention" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">7. Data Retention</a>
    <a href="#rights" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">8. Your Rights &amp; Requests</a>
    <a href="#children" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">9. Children&rsquo;s Privacy</a>
    <a href="#updates" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">10. Policy Updates</a>
    <a href="#contact" class="px-2.5 py-1.5 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-emerald-50 hover:text-emerald-800 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 transition-colors">11. Contact &amp; Grievance</a>
@endsection

@section('content')
    <section id="scope" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">1. Scope &amp; Applicability</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            This policy applies to the browser-based web software operated by <strong>{{ $societyName }}</strong> on <strong>{{ $portalDomain }}</strong> and its authorized web portals, including the Super Admin Portal, dedicated Branch Login Portals (<code class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-white/10 text-xs">/branch/{code}/login</code>), Staff Workspace, and Common Agent Web Portal (<code class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-white/10 text-xs">/agent/login</code>).
        </p>
        <p class="mt-3 text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            For our dedicated Android/iOS mobile application for field agents, please review our separate
            <a href="{{ route('privacy-policy.app') }}" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">Mobile App Privacy Policy</a>.
        </p>
    </section>

    <section id="information-collected" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-4">2. Information We Collect &amp; Process</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Account &amp; Authentication Data</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Full name, email address, username, Agent ID / Member Code, Staff Code / Employee ID, assigned branch, role and permission grants, profile photos, hashed passwords, password reset tokens, and signed login links.
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Customer &amp; KYC Records</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Member/customer names, customer numbers, mobile numbers, email addresses, date of birth, residential address, PIN code, nominee details, ID type/number, uploaded ID documents, address proofs, and KYC verification notes.
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Financial &amp; Operational Records</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Deposit accounts, scheme selections, Pigmi daily collection records, payment methods, UTR/reference numbers, payment proof screenshots, settlements, reversals, shareholdings, certificates, commissions, leads, targets, and promotion evaluations.
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 dark:bg-[#16211B] border border-gray-200/80 dark:border-white/10 p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Audit, Support &amp; Technical Logs</h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Login, logout, failed login attempts, password change events, verification/approval/rejection actions, timestamps, session identifiers, IP/request metadata, profile change requests, and support ticket messages.
                </p>
            </div>
        </div>
    </section>

    <section id="how-we-use" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">3. How We Use Information</h2>
        <ul class="flex flex-col gap-2.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed list-disc pl-5">
            <li>To authenticate authorized Super Admins, Branch Admins, Staff, and Field Agents and enforce branch-level and role-based access controls.</li>
            <li>To administer deposits, Pigmi daily collections, shareholding records, commissions, targets, promotions, settlements, and financial reports.</li>
            <li>To review customer KYC documentation, payment evidence, and agent profile change requests accurately.</li>
            <li>To deliver operational emails including account welcome credentials, password reset links, magic login links, payment/share receipts, and administrative notices.</li>
            <li>To maintain comprehensive audit trails, investigate unauthorized access attempts, prevent fraud, and fulfill statutory co-operative society compliance requirements.</li>
        </ul>
    </section>

    <section id="cookies" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">4. Cookies &amp; Browser Local Storage</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-3">
            Our web software uses only strictly necessary cookies and local browser storage required for secure operation and usability:
        </p>
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
            <table class="w-full text-left text-xs sm:text-sm">
                <thead class="bg-gray-50 dark:bg-[#16211B] text-gray-700 dark:text-gray-200 font-semibold border-b border-gray-200 dark:border-white/10">
                    <tr>
                        <th class="px-4 py-3">Mechanism</th>
                        <th class="px-4 py-3">Purpose</th>
                        <th class="px-4 py-3">Category</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/10 text-gray-600 dark:text-gray-300">
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">Session Cookie</td>
                        <td class="px-4 py-3">Maintains your authenticated session securely across portal pages.</td>
                        <td class="px-4 py-3">Strictly Necessary</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">XSRF-TOKEN Cookie</td>
                        <td class="px-4 py-3">Protects form submissions and requests against cross-site request forgery.</td>
                        <td class="px-4 py-3">Security</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">Remember Me Cookie</td>
                        <td class="px-4 py-3">Optional cookie set only when you check &ldquo;Remember Me&rdquo; on sign-in.</td>
                        <td class="px-4 py-3">Functional (Optional)</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">Local Storage (Theme)</td>
                        <td class="px-4 py-3">Remembers your preferred light or dark appearance on login and portal pages.</td>
                        <td class="px-4 py-3">Preference</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs sm:text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            We do <strong>not</strong> use third-party advertising cookies, behavioral profiling cookies, or cross-site marketing trackers.
        </p>
    </section>

    <section id="sharing" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">5. Data Sharing &amp; Access Controls</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-3">
            We do <strong>not</strong> sell, rent, or trade personal information. Data is accessed or disclosed only in the following circumstances:
        </p>
        <ul class="flex flex-col gap-2.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed list-disc pl-5">
            <li><strong>Authorized Internal Personnel:</strong> Central Super Administrators, designated Branch Administrators, Staff, and assigned Agents view only records permitted by their roles and branch assignments.</li>
            <li><strong>Essential Infrastructure &amp; Email Providers:</strong> Trusted hosting, storage, and SMTP/IMAP mail services used strictly to run the portal and send transactional notifications and receipts.</li>
            <li><strong>Legal &amp; Regulatory Compliance:</strong> Disclosures required by applicable laws, co-operative society regulations, auditors, courts, or governmental authorities.</li>
        </ul>
    </section>

    <section id="security" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">6. Security Safeguards</h2>
        <ul class="flex flex-col gap-2.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed list-disc pl-5">
            <li><strong>Encrypted Transit:</strong> Portal communications are served over HTTPS/TLS in production environments.</li>
            <li><strong>Credential Protection:</strong> Primary user passwords are hashed using modern adaptive algorithms (Argon2id with bcrypt fallback). Where restricted administrative recovery records exist for agent accounts, those fields are stored encrypted and accessible only to authorized Super Administrators.</li>
            <li><strong>Portal Isolation &amp; Rate Limiting:</strong> Authentication routes apply throttling protections, strict role checks, branch isolation checks, and CSRF token verification.</li>
            <li><strong>Controlled Document Access:</strong> Receipts, share certificates, and uploaded payment evidence use authenticated routes or cryptographically signed temporary URLs.</li>
            <li><strong>Audit Logging:</strong> Sensitive authentication and operational events are recorded for security oversight and accountability.</li>
        </ul>
    </section>

    <section id="retention" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">7. Data Retention</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            Account, customer, KYC, deposit, Pigmi collection, share, commission, and audit records are retained for as long as needed to deliver services and fulfill statutory accounting, tax, co-operative society regulatory, audit, and dispute-resolution requirements. When records are no longer required by law or society bylaws, they are archived, anonymized, or securely deleted.
        </p>
    </section>

    <section id="rights" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">8. Your Rights &amp; Data Requests</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed mb-3">
            In accordance with applicable Indian data protection laws (including the Digital Personal Data Protection Act, 2023, as applicable), authorized users and members may request:
        </p>
        <ul class="flex flex-col gap-2 text-sm text-gray-600 dark:text-gray-300 leading-relaxed list-disc pl-5">
            <li>Access to a summary of personal data associated with your account or membership.</li>
            <li>Correction of inaccurate personal details (for agents, protected fields such as name, phone, email, locality, and photo are updated through the verified profile change request workflow).</li>
            <li>Deactivation or deletion of account access, subject to mandatory financial, KYC, and audit retention obligations under applicable law.</li>
            <li>Redressal of any privacy concern or grievance via the contact details below.</li>
        </ul>
    </section>

    <section id="children" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">9. Children&rsquo;s Privacy</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            Our management software and portals are designed exclusively for authorized adult administrators, branch staff, and field agents (aged 18 and above). We do not knowingly allow children to register portal accounts or use this software directly.
        </p>
    </section>

    <section id="updates" class="scroll-mt-24 rounded-2xl bg-white dark:bg-[#111A15] border border-gray-200 dark:border-white/10 p-6 sm:p-7 shadow-2xs">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">10. Changes to This Policy</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
            We may update this Software Privacy Policy periodically to reflect software improvements, operational practices, or legal obligations. Any revisions will be posted on this page with an updated &ldquo;Last Updated&rdquo; date.
        </p>
    </section>

    <section id="contact" class="scroll-mt-24 rounded-2xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/50 p-6 sm:p-7">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-2">11. Contact &amp; Grievance Redressal</h2>
        <p class="text-sm text-gray-700 dark:text-gray-200 leading-relaxed mb-4">
            If you have questions about this Software Privacy Policy, wish to exercise your data rights, or need to report a privacy concern, please contact:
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

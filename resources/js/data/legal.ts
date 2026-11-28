/*
 * Legal content shown in two places:
 *  - the popups on the registration page (components/auth/terms-dialog.tsx)
 *  - the full pages at /terms and /privacy (components/public/legal-page.tsx)
 * Edit the wording here and both places update.
 */

// ---------------------------------------------------------------------------
// FILL THESE IN: they appear in the documents and on the page headers.
// ---------------------------------------------------------------------------
export const EFFECTIVE_DATE = `November 28, 2026`;

export const COMPANY = {
    name: `GR3AT A's Event Styling Services`,
    product: `E-VenturePro`,
    address: `Altezza, Deparo, Caloocan City, Philippines`,
    email: `gr3ataseventsstyling@gmail.com`,
    phone: `09175352156`,
    /** Name and email of the Data Protection Officer / privacy contact. Shown in the Privacy Policy once filled in. */
    privacyContact: ``,
};

// ---------------------------------------------------------------------------
// Types
// ---------------------------------------------------------------------------
export type LegalBlock =
    | { type: 'p'; text: string }
    /** A small heading inside a section, e.g. "1.1. Account and Personal Information" */
    | { type: 'sub'; text: string }
    /** Numbered clauses. Each item starts with its number, e.g. "2.1. Customers must..." */
    | { type: 'clauses'; items: string[] }
    | { type: 'list'; items: string[] }
    /** The company contact details. dpo: also show the privacy contact line. */
    | { type: 'contact'; dpo?: boolean };

export type LegalSection = { title: string; blocks: LegalBlock[] };

export type LegalDocument = {
    slug: 'terms' | 'privacy';
    /** Full title, used as the page heading */
    title: string;
    /** Short title, used in popups and the browser tab */
    shortTitle: string;
    intro: string[];
    sections: LegalSection[];
    closing: string;
};

// ---------------------------------------------------------------------------
// TERMS AND CONDITIONS
// (Use **double asterisks** for bold text.)
// ---------------------------------------------------------------------------
export const termsAndConditions: LegalDocument = {
    slug: 'terms',
    title: `Terms and Conditions`,
    shortTitle: `Terms & Conditions`,
    intro: [
        `These Terms and Conditions (“Terms”) govern access to and use of E-VenturePro, including its public-facing website, customer account, project-management functions, 2D Design Layout Tool, appointment scheduling, project documents, payment-record features, notifications, and related services (collectively, the “Platform”).`,
        `The Platform is operated for GR3AT A's Event Styling Services (“GR3AT A's,” “we,” “us,” or “our”). “You” or “User” means any person who visits, registers for, or uses the Platform, including customers and authorized personnel.`,
        `By accessing or using the Platform, creating an account, or selecting an acceptance control where presented, you acknowledge that you have read and agree to these Terms. If you do not agree, do not create an account or use features that require acceptance.`,
        `These Terms do not replace a separate project contract, approved quotation, or other written agreement; where a signed project contract specifically governs a project matter, that contract controls to the extent of a direct conflict.`,
    ],
    sections: [
        {
            title: `Eligibility and Account Registration`,
            blocks: [
                { type: 'p', text: `You must provide accurate, current, and complete information when registering and keep your account details updated.` },
                { type: 'p', text: `Customer accounts must be registered and used by the individual to whom they belong. Do not impersonate another person or register using another person's email without authority.` },
                { type: 'p', text: `Email verification may be required before an account becomes active. Google sign-in may be offered; use of Google authentication is also subject to Google's terms and privacy practices.` },
                { type: 'p', text: `You are responsible for maintaining the confidentiality of your password and for activity carried out through your account. Notify us promptly at ${COMPANY.email} if you suspect unauthorized access.` },
                { type: 'p', text: `Do not share credentials or allow another person to use your account. We may suspend access where we reasonably believe an account is compromised or being misused.` },
            ],
        },
        {
            title: `User Roles and Authorized Access`,
            blocks: [
                {
                    type: 'p',
                    text: `The Platform uses role-based permissions. Depending on the account assigned, authorized users may include the Owner, Project Manager, Design Specialist, Bookkeeper, Technical Administrator, and Customer. Each user may access only the functions and records permitted for their assigned role. Internal users must access customer, project, design, and financial information only for legitimate business duties and must keep such information confidential.`,
                },
            ],
        },
        {
            title: `Platform Features and Project Workflow`,
            blocks: [
                {
                    type: 'p',
                    text: `The Platform may allow customers to view services, packages, pricing, sample works and FAQs; submit service requests and project specifications; create preliminary 2D layouts; request appointments; review design proposals; request revisions; approve proposals; view project updates; submit payment records and receipts; and submit ratings or reviews. Internal users may manage requests, projects, schedules, design proposals, contracts, work orders, payment records, expenses, and reports.`,
                },
                {
                    type: 'p',
                    text: `Features may be updated, changed, limited, or temporarily unavailable for maintenance, security, operational, or technical reasons. We will use reasonable efforts to keep the Platform accessible but do not guarantee uninterrupted or error-free availability.`,
                },
            ],
        },
        {
            title: `Service Requests, Appointments and Project Confirmation`,
            blocks: [
                { type: 'p', text: `A submitted service request or appointment request is an inquiry and does not, by itself, create a confirmed booking or guarantee that a date, venue, service, personnel, or materials are available.` },
                { type: 'p', text: `A request becomes accepted only when GR3AT A's communicates acceptance through the Platform or another authorized written channel and any required project documentation or deposit conditions have been satisfied.` },
                { type: 'p', text: `You must provide accurate event details, event type, theme, budget, event date, venue, dimensions (where known), contact details, and other specifications reasonably needed to assess the request.` },
                { type: 'p', text: `You are responsible for reviewing appointment details and promptly notifying us of errors or changes. Appointment availability may change until confirmed.` },
                { type: 'p', text: `Site inspections, venue access, permits, venue rules, supplier availability, and other project dependencies may affect feasibility, schedule, and final pricing.` },
            ],
        },
        {
            title: `2D Design Layout Tool and Quotations`,
            blocks: [
                { type: 'p', text: `The 2D Design Layout Tool allows customers to select items from a pre-priced asset library, arrange items within available layout templates, and add descriptions of custom or placeholder items where supported.` },
                { type: 'p', text: `Any automatically generated amount or quotation from the 2D Design Layout Tool is an initial material-cost estimate for reference only. It is not a final project quotation, binding offer, or guarantee of the total project cost.` },
                { type: 'p', text: `The final quotation is subject to review, adjustment, and approval by the Project Manager, taking into account project scope, labor, fabrication, installation, venue conditions, logistics, materials, taxes (if applicable), and other project-specific factors.` },
                { type: 'p', text: `A design layout is a planning aid and may not reflect every physical, structural, venue, safety, or installation condition. Final implementation is subject to approved project documents and practical site assessment.` },
                { type: 'p', text: `You must review the final quotation, design proposal, scope, schedule, inclusions, exclusions, and payment terms before approving or signing.` },
            ],
        },
        {
            title: `Contracts, Approvals and Revisions`,
            blocks: [
                {
                    type: 'p',
                    text: `Project contracts and other official project documents may be generated through the Platform for review and download. Where the Platform permits electronic signing or uploading of a physically signed document, you must ensure that the person signing has authority to do so. A project proceeds according to the terms of the applicable signed contract and approved documents.`,
                },
                {
                    type: 'p',
                    text: `Customers may approve a design proposal or request revisions through available Platform functions. Revision requests should be clear, accurate, and submitted within any deadline stated in the project documents. The number of included revisions, additional revision charges, approval deadlines, cancellation terms, and consequences of late changes must be governed by the applicable quotation or signed project contract.`,
                },
            ],
        },
        {
            title: `Payments and Payment Records`,
            blocks: [
                { type: 'p', text: `The Platform may display a QR Ph code and allow customers to upload proof of payment. The Platform is used to record and track payment information; uploading a receipt is not itself confirmation that funds have been received or cleared.` },
                { type: 'p', text: `Payments are subject to verification by authorized GR3AT A's personnel. A payment is treated as received only after verification and recording by the business.` },
                { type: 'p', text: `Cash and cheque payments may be recorded by the Project Manager or other authorized personnel. Customers should request and retain an appropriate acknowledgment or receipt.` },
                { type: 'p', text: `The Platform does not process credit-card or debit-card payments, as described in the current system specification. Do not upload full card numbers, CVVs, PINs, passwords, or other payment credentials.` },
                { type: 'p', text: `You must submit genuine, unaltered proof of payment and must not make false payment claims. Suspected fraudulent or duplicate records may be rejected and may result in account restriction or legal action.` },
                { type: 'p', text: `The final amount due, deposit, installment schedule, due dates, refunds, cancellation charges, and consequences of late or missed payments are governed by the approved quotation and signed project contract.` },
            ],
        },
        {
            title: `Customer Content and Uploaded Files`,
            blocks: [
                {
                    type: 'p',
                    text: `You may submit project details, event themes, budgets, venue information, reference images, layout selections, comments, reviews, and files such as signed contracts or payment receipts (“User Content”). You retain ownership of User Content to the extent you own it. You grant GR3AT A's a limited, non-exclusive permission to host, store, reproduce, display, and use it only as reasonably necessary to evaluate requests, prepare and deliver services, administer projects and payments, provide customer support, and operate and secure the Platform.`,
                },
                { type: 'p', text: `You represent that you own or have permission to submit each file and that its use for the project will not violate another person's rights.` },
                { type: 'p', text: `Do not upload unlawful, defamatory, deceptive, infringing, malicious, or irrelevant content; malware; or another person's personal information without a lawful basis and authority.` },
                { type: 'p', text: `Do not upload sensitive payment credentials or unnecessary sensitive personal information.` },
                { type: 'p', text: `We may restrict or remove content that violates these Terms or applicable law, while preserving records where required for legitimate business, security, or legal purposes.` },
            ],
        },
        {
            title: `Intellectual Property`,
            blocks: [
                {
                    type: 'p',
                    text: `The Platform's software, interface, branding, text, graphics, templates, asset-library materials, and other platform components are owned by or licensed to GR3AT A's or their respective rights holders and are protected by applicable intellectual-property laws. Except for the limited right to use the Platform for its intended purpose, no ownership or license is transferred to you.`,
                },
                {
                    type: 'p',
                    text: `Customer-supplied references remain subject to the customer's rights and third-party rights. Ownership, permitted use, delivery, reproduction, portfolio display, and licensing of project-specific designs, proposals, layouts, photographs, and final deliverables must be determined by the applicable project contract or written agreement. Nothing in these Terms grants either party rights beyond those expressly stated in that agreement.`,
                },
            ],
        },
        {
            title: `Acceptable Use and Prohibited Conduct`,
            blocks: [
                { type: 'p', text: `You agree not to:` },
                {
                    type: 'list',
                    items: [
                        `Use the Platform for an unlawful purpose, fraud, harassment, impersonation, or infringement of another person's rights.`,
                        `Attempt to access another user's account, project, financial record, file, or restricted administrative function.`,
                        `Probe, scan, disrupt, overload, reverse engineer, or interfere with the Platform or its security, except where expressly authorized by law.`,
                        `Upload viruses, malicious code, harmful scripts, or files intended to compromise systems.`,
                        `Scrape, copy, republish, or commercially exploit Platform content or asset-library materials without permission.`,
                        `Submit false project details, fabricated receipts, misleading reviews, or unauthorized documents.`,
                        `Use the Platform in a way that compromises its availability, confidentiality, integrity, or the privacy of other users.`,
                    ],
                },
            ],
        },
        {
            title: `Third-Party Services and Links`,
            blocks: [
                {
                    type: 'p',
                    text: `The Platform may rely on or connect with third-party services, including Google authentication, Supabase database or storage infrastructure, and email delivery services such as Gmail SMTP. Third-party services are governed by their own terms and privacy notices. We are not responsible for independent third-party websites or services, but we will take reasonable steps to select and manage service providers involved in processing Platform information.`,
                },
            ],
        },
        {
            title: `Notifications and Electronic Communications`,
            blocks: [
                {
                    type: 'p',
                    text: `You agree that service-related communications may be sent through the Platform and to the email address associated with your account. These may include verification messages, appointment confirmations, project assignments, deadline reminders, project status changes, payment updates, and other operational notices. Keep your email address current and check spam or junk folders. Operational notifications are not a substitute for reviewing your project contract or contacting the business about urgent matters.`,
                },
            ],
        },
        {
            title: `Suspension and Termination`,
            blocks: [
                {
                    type: 'p',
                    text: `We may temporarily restrict, suspend, or terminate access where reasonably necessary to protect the Platform, users, business records, or legal rights; address suspected fraud, unauthorized access, security risks, or violations of these Terms; comply with law; or discontinue a feature or service. Where reasonably practicable, we will provide notice and an opportunity to address the issue. Suspension of Platform access does not automatically cancel a signed project contract or erase payment obligations. Data will be retained or deleted in accordance with the Privacy Policy and applicable law.`,
                },
            ],
        },
        {
            title: `Disclaimers`,
            blocks: [
                {
                    type: 'p',
                    text: `The Platform is provided as an administrative and project-coordination tool. To the extent permitted by law, we do not warrant that it will always be available, uninterrupted, secure, or free of errors, or that preliminary layouts and estimates will exactly match final site conditions or final project costs. The final scope, price, deliverables, schedule, cancellation rights, and warranties for event styling services are those stated in the applicable approved quotation and signed contract.`,
                },
                {
                    type: 'p',
                    text: `Nothing in these Terms excludes any consumer right, statutory protection, or liability that cannot lawfully be excluded under Philippine law.`,
                },
            ],
        },
        {
            title: `Limitation of Liability`,
            blocks: [
                {
                    type: 'p',
                    text: `To the extent permitted by applicable law, GR3AT A's will not be liable for indirect, incidental, special, or consequential loss arising from inability to access the Platform, user error, inaccurate information supplied by a user, or third-party service interruption. This clause does not exclude liability for fraud, willful misconduct, gross negligence where exclusion is prohibited, breach of mandatory legal duties, personal injury, or any other liability that cannot be limited by law. Any liability arising from the event styling services themselves will be governed by the applicable project contract and Philippine law.`,
                },
            ],
        },
        {
            title: `Indemnity`,
            blocks: [
                {
                    type: 'p',
                    text: `To the extent permitted by law, you agree to be responsible for losses, claims, and reasonable costs directly arising from your unlawful use of the Platform, your material breach of these Terms, or your infringement of another person's rights. This does not require you to indemnify GR3AT A's for its own unlawful conduct, negligence, or breach of obligations.`,
                },
            ],
        },
        {
            title: `Changes to the Platform or These Terms`,
            blocks: [
                {
                    type: 'p',
                    text: `We may revise these Terms to reflect changes in the Platform, business operations, or applicable law. The updated version will show a revised “Last updated” date and will be made available through the Platform. If a change materially affects user rights or the purposes of data processing, we will provide notice and obtain any consent required by law. Continued use after an effective update constitutes acceptance only to the extent permitted by law.`,
                },
            ],
        },
        {
            title: `Governing Law and Disputes`,
            blocks: [
                {
                    type: 'p',
                    text: `These Terms are governed by the laws of the Republic of the Philippines. The parties will first attempt in good faith to resolve disputes through written notice and discussion. If unresolved, disputes may be brought before the courts or appropriate bodies with jurisdiction under Philippine law. Nothing here prevents a consumer from exercising rights before a competent government agency or tribunal.`,
                },
            ],
        },
        {
            title: `Severability, Entire Agreement and Waiver`,
            blocks: [
                {
                    type: 'p',
                    text: `If any provision is held invalid or unenforceable, the remaining provisions will remain effective. These Terms, together with the Privacy Policy and any applicable signed project contract or approved quotation, constitute the agreement governing Platform use. A failure to enforce a provision is not a waiver of the right to enforce it later.`,
                },
            ],
        },
        {
            title: `Contact Information`,
            blocks: [
                { type: 'p', text: `Questions about these Terms may be directed to GR3AT A's Event Styling Services at:` },
                { type: 'contact' },
            ],
        },
    ],
    closing: `By using E-VenturePro, you acknowledge that you have read and agreed to these Terms and Conditions.`,
};

// ---------------------------------------------------------------------------
// PRIVACY POLICY
// ---------------------------------------------------------------------------
export const privacyPolicy: LegalDocument = {
    slug: 'privacy',
    title: `Privacy Policy`,
    shortTitle: `Privacy Policy`,
    intro: [`Operated by ${COMPANY.name}, ${COMPANY.address}.`],
    sections: [
        {
            title: `Introduction`,
            blocks: [
                { type: 'p', text: `GR3AT A's Event Styling Services values the privacy and security of individuals who access and use E-VenturePro.` },
                {
                    type: 'p',
                    text: `This Privacy Policy explains how the system collects, uses, stores, processes, and protects personal information obtained from customers, employees, and authorized personnel through the platform.`,
                },
                {
                    type: 'p',
                    text: `E-VenturePro is committed to respecting the privacy rights of its users and complying with Republic Act No. 10173, also known as the **Data Privacy Act of 2012**, its Implementing Rules and Regulations, and other applicable regulations issued by the National Privacy Commission (NPC).`,
                },
                {
                    type: 'p',
                    text: `By using E-VenturePro and submitting personal information, users acknowledge that they have been informed of the data processing activities described in this policy.`,
                },
            ],
        },
        {
            title: `Information We Collect`,
            blocks: [
                {
                    type: 'p',
                    text: `E-VenturePro may collect and process the following categories of information depending on the user's role and activities within the system.`,
                },
                { type: 'sub', text: `2.1. Personal and Account Information` },
                { type: 'p', text: `When users register or maintain an account, the system may collect:` },
                {
                    type: 'list',
                    items: [`Full name`, `Email address`, `Contact number`, `Username and account credentials`, `Assigned user role`, `Account status and relevant account information`],
                },
                { type: 'sub', text: `2.2. Customer and Project Information` },
                { type: 'p', text: `When customers submit service requests or manage projects, the system may collect:` },
                {
                    type: 'list',
                    items: [
                        `Event type and event theme`,
                        `Preferred event date and schedule`,
                        `Venue name and address`,
                        `Project budget`,
                        `Design preferences and specifications`,
                        `Project requirements and instructions`,
                        `Consultation and ocular visit details`,
                        `Customer feedback and revision requests`,
                    ],
                },
                { type: 'sub', text: `2.3. Uploaded Files and Design Information` },
                { type: 'p', text: `The system may collect and store files submitted by users, including:` },
                {
                    type: 'list',
                    items: [
                        `Event reference images and design inspirations`,
                        `2D design layouts and design proposals`,
                        `3D visualization files uploaded in supported formats`,
                        `Signed project contracts`,
                        `Project-related documents`,
                        `Payment receipts and proof of payment`,
                    ],
                },
                { type: 'sub', text: `2.4. Payment and Financial Information` },
                { type: 'p', text: `To support payment monitoring and financial record management, E-VenturePro may process:` },
                {
                    type: 'list',
                    items: [
                        `Payment amounts`,
                        `Payment dates`,
                        `Payment methods`,
                        `Payment status`,
                        `Uploaded payment receipts`,
                        `Outstanding balances`,
                        `Additional project charges`,
                        `Financial transaction and billing records`,
                    ],
                },
                {
                    type: 'p',
                    text: `Payments made through QR Ph are initiated using the supported payment process. The system collects payment information and supporting documents needed for verification and record-keeping.`,
                },
                { type: 'p', text: `E-VenturePro does not support or process credit or debit card payments.` },
                { type: 'sub', text: `2.5. Employee and Internal Business Information` },
                { type: 'p', text: `For project coordination and internal operations, the system may process:` },
                {
                    type: 'list',
                    items: [
                        `Employee names and contact information`,
                        `Assigned roles and responsibilities`,
                        `Project assignments`,
                        `Work schedules and deadlines`,
                        `Fabrication and installation assignments`,
                        `Project progress and task updates`,
                    ],
                },
                { type: 'sub', text: `2.6. System and Technical Information` },
                {
                    type: 'p',
                    text: `When applicable, the system may also process technical information necessary for platform security and operation, such as:`,
                },
                {
                    type: 'list',
                    items: [
                        `Login and session information`,
                        `Account activity and system interaction records`,
                        `Technical logs and error information`,
                        `Information necessary to maintain system functionality and security`,
                    ],
                },
            ],
        },
        {
            title: `Purpose of Data Collection and Processing`,
            blocks: [
                {
                    type: 'p',
                    text: `E-VenturePro collects and processes personal information only for specified and legitimate business and operational purposes, including:`,
                },
                {
                    type: 'clauses',
                    items: [
                        `3.1. **Account Management:** To register users, authenticate accounts, and assign appropriate system permissions.`,
                        `3.2. **Customer Service Requests:** To receive, evaluate, and manage event styling inquiries and project requests.`,
                        `3.3. **Appointment Management:** To schedule consultations and ocular visits.`,
                        `3.4. **Project Management:** To coordinate project activities, schedules, deadlines, and employee assignments.`,
                        `3.5. **Design Proposal Management:** To prepare, review, update, and approve design layouts and proposals.`,
                        `3.6. **Quotation and Billing:** To calculate project costs, prepare quotations, and maintain billing records.`,
                        `3.7. **Payment Verification:** To validate submitted payment receipts, monitor balances, and maintain financial records.`,
                        `3.8. **Notifications:** To send relevant project updates, appointment confirmations, deadlines, and account-related announcements.`,
                        `3.9. **Reporting and Business Operations:** To generate operational, project, and financial reports.`,
                        `3.10. **Security and Compliance:** To protect the platform against unauthorized access, maintain system integrity, and comply with applicable legal obligations.`,
                    ],
                },
                {
                    type: 'p',
                    text: `Personal information shall not be processed for purposes unrelated to those declared in this policy unless another lawful basis permits such processing and the user is properly informed where required.`,
                },
            ],
        },
        {
            title: `Legal Basis for Processing`,
            blocks: [
                {
                    type: 'p',
                    text: `In accordance with the Data Privacy Act of 2012, E-VenturePro processes personal information only when a lawful basis for processing exists.`,
                },
                { type: 'p', text: `Depending on the circumstances, processing may be based on:` },
                {
                    type: 'list',
                    items: [
                        `**Consent:** When users voluntarily provide their personal information and agree to a specific processing activity.`,
                        `**Contractual Necessity:** When processing is necessary to fulfill a service request, manage an approved project, or perform obligations under an agreement.`,
                        `**Legal Obligation:** When processing is necessary to comply with applicable Philippine laws and regulations.`,
                        `**Legitimate Interests:** When processing is necessary for legitimate business interests, provided that such interests do not override the fundamental rights and freedoms of the data subject.`,
                    ],
                },
                {
                    type: 'p',
                    text: `Where consent is the applicable legal basis, users may withdraw their consent, subject to legal limitations and any other lawful basis that may independently justify continued processing.`,
                },
            ],
        },
        {
            title: `Data Sharing and Disclosure`,
            blocks: [
                {
                    type: 'p',
                    text: `GR3AT A's Event Styling Services does not authorize the unauthorized disclosure or sale of users' personal information.`,
                },
                {
                    type: 'p',
                    text: `However, personal information may be accessed or disclosed when necessary for legitimate operational purposes, including:`,
                },
                { type: 'sub', text: `5.1. Authorized Company Personnel` },
                { type: 'p', text: `Relevant information may be accessed by authorized personnel according to their assigned system roles.` },
                { type: 'p', text: `For example:` },
                {
                    type: 'list',
                    items: [
                        `Project Managers may access customer requests, project details, proposals, and payment verification records.`,
                        `Design Specialists may access assigned project information and design requirements.`,
                        `Bookkeepers may access financial transactions, billing information, and payment records.`,
                        `Technical Administrators may manage user accounts, roles, and system permissions.`,
                        `The Owner may access business dashboards and relevant operational reports.`,
                    ],
                },
                { type: 'p', text: `Access is limited according to the responsibilities and permissions assigned to each user.` },
                { type: 'sub', text: `5.2. Service Providers and Third Parties` },
                {
                    type: 'p',
                    text: `Information may be processed by authorized third-party service providers when necessary to support the system's operations, such as hosting, database management, email delivery, payment-related services, or file storage.`,
                },
                {
                    type: 'p',
                    text: `Such providers must be subject to appropriate confidentiality and data protection safeguards, consistent with applicable laws.`,
                },
                { type: 'sub', text: `5.3. Legal and Regulatory Requirements` },
                {
                    type: 'p',
                    text: `Information may be disclosed when required by law, lawful orders, regulatory authorities, or other legally recognized circumstances.`,
                },
                {
                    type: 'p',
                    text: `Personal information shall not be disclosed to unauthorized individuals or organizations for unrelated purposes.`,
                },
            ],
        },
        {
            title: `Data Storage and Retention`,
            blocks: [
                {
                    type: 'p',
                    text: `Personal information collected through E-VenturePro shall be stored in the system's designated databases and file storage facilities.`,
                },
                {
                    type: 'p',
                    text: `GR3AT A's Event Styling Services shall retain personal information only for as long as necessary to fulfill the purposes for which it was collected, including:`,
                },
                {
                    type: 'list',
                    items: [
                        `Maintaining active user accounts.`,
                        `Managing ongoing and completed projects.`,
                        `Preserving project proposals and approved contracts.`,
                        `Maintaining payment records and financial documentation.`,
                        `Addressing customer concerns and contractual obligations.`,
                        `Complying with applicable legal and regulatory requirements.`,
                    ],
                },
                {
                    type: 'p',
                    text: `When personal information is no longer necessary for its intended purpose and there is no legal or legitimate reason to retain it, it shall be securely disposed of, deleted, anonymized, or otherwise handled in accordance with applicable requirements.`,
                },
                {
                    type: 'p',
                    text: `Certain records may be retained beyond account closure when necessary for legal claims, financial obligations, or statutory record-keeping requirements.`,
                },
            ],
        },
        {
            title: `Data Security Measures`,
            blocks: [
                {
                    type: 'p',
                    text: `GR3AT A's Event Styling Services recognizes the importance of protecting personal information against unauthorized access, disclosure, alteration, loss, or destruction.`,
                },
                { type: 'p', text: `E-VenturePro is designed to incorporate security measures such as:` },
                { type: 'sub', text: `7.1. Technical Safeguards` },
                {
                    type: 'list',
                    items: [
                        `Password hashing to protect stored account credentials.`,
                        `Secure HTTPS connections for data transmission.`,
                        `Session management to help prevent unauthorized account access.`,
                        `Role-Based Access Control (RBAC) to restrict access to authorized functions.`,
                        `Appropriate access restrictions for sensitive project and financial records.`,
                    ],
                },
                { type: 'sub', text: `7.2. Organizational Safeguards` },
                {
                    type: 'list',
                    items: [
                        `Limiting access to personal information based on assigned responsibilities.`,
                        `Requiring authorized personnel to handle confidential information appropriately.`,
                        `Implementing procedures for managing user accounts and permissions.`,
                        `Addressing suspected unauthorized access and security incidents.`,
                    ],
                },
                { type: 'sub', text: `7.3. Backup and Recovery` },
                {
                    type: 'p',
                    text: `The system documentation includes scheduled and manual database backup mechanisms intended to support data recovery and business continuity.`,
                },
                {
                    type: 'p',
                    text: `These measures are intended to reduce the risk of data loss and help maintain the availability of important project and business records.`,
                },
            ],
        },
        {
            title: `Data Breach and Security Incidents`,
            blocks: [
                {
                    type: 'p',
                    text: `In the event of a suspected or confirmed personal data breach, GR3AT A's Event Styling Services shall take appropriate steps to investigate, contain, and address the incident.`,
                },
                {
                    type: 'p',
                    text: `When the breach meets the applicable legal notification requirements under the Data Privacy Act and its Implementing Rules and Regulations, the organization shall notify the National Privacy Commission and affected data subjects within the legally prescribed period.`,
                },
                {
                    type: 'p',
                    text: `Under applicable NPC rules, a qualifying breach requiring notification must generally be reported within seventy-two (72) hours from knowledge of, or reasonable belief that, a personal data breach has occurred.`,
                },
                {
                    type: 'p',
                    text: `Affected individuals shall be provided with relevant information about the incident and appropriate guidance on steps they may take to reduce potential risks.`,
                },
            ],
        },
        {
            title: `Rights of Data Subjects`,
            blocks: [
                {
                    type: 'p',
                    text: `Under Republic Act No. 10173, users whose personal information is processed by E-VenturePro are entitled to the following rights, subject to the conditions and limitations provided by law:`,
                },
                { type: 'sub', text: `9.1. Right to Be Informed` },
                {
                    type: 'p',
                    text: `Users have the right to know whether their personal information is being collected, stored, or processed and the purposes for which it is used.`,
                },
                { type: 'sub', text: `9.2. Right to Access` },
                {
                    type: 'p',
                    text: `Users may request reasonable access to their personal information held by the organization, including information regarding its processing and disclosure, as provided by law.`,
                },
                { type: 'sub', text: `9.3. Right to Rectification` },
                { type: 'p', text: `Users may request the correction of inaccurate, incomplete, or outdated personal information.` },
                { type: 'sub', text: `9.4. Right to Erasure or Blocking` },
                {
                    type: 'p',
                    text: `Users may request the blocking, removal, or destruction of their personal information when the applicable legal grounds are established.`,
                },
                { type: 'p', text: `This right may be subject to lawful retention requirements and other exceptions under applicable laws.` },
                { type: 'sub', text: `9.5. Right to Object` },
                {
                    type: 'p',
                    text: `Users may object to the processing of their personal information when the conditions under the Data Privacy Act permit such objection.`,
                },
                { type: 'sub', text: `9.6. Right to Data Portability` },
                {
                    type: 'p',
                    text: `Where applicable, users may request a copy of their personal information in a commonly used electronic or structured format.`,
                },
                { type: 'sub', text: `9.7. Right to File a Complaint` },
                {
                    type: 'p',
                    text: `Users may file a complaint with the National Privacy Commission if they believe their personal information has been mishandled or their data privacy rights have been violated.`,
                },
                { type: 'sub', text: `9.8. Right to Damages` },
                {
                    type: 'p',
                    text: `Users may seek indemnification for damages sustained as a result of inaccurate, incomplete, outdated, false, unlawfully obtained, or unauthorized use of their personal information, as provided by law.`,
                },
            ],
        },
        {
            title: `Cookies and Similar Technologies`,
            blocks: [
                {
                    type: 'p',
                    text: `E-VenturePro may use cookies or similar technologies when necessary to support essential website functionality, maintain user sessions, and improve system performance.`,
                },
                {
                    type: 'p',
                    text: `Where applicable, users shall be informed of the use of non-essential cookies and provided with appropriate choices.`,
                },
                { type: 'p', text: `Information collected through such technologies shall only be used for legitimate and disclosed purposes.` },
            ],
        },
        {
            title: `Third-Party Websites and Services`,
            blocks: [
                { type: 'p', text: `E-VenturePro may contain links, integrations, or references to external platforms and services.` },
                {
                    type: 'p',
                    text: `Examples may include the bank or e-wallet apps customers use to pay through QR Ph, and external platforms used for 3D design creation.`,
                },
                { type: 'p', text: `These third-party services operate under their own privacy policies, terms, and security practices.` },
                {
                    type: 'p',
                    text: `GR3AT A's Event Styling Services does not control the independent privacy practices of external platforms. Users are encouraged to review the relevant policies before providing information directly to those services.`,
                },
            ],
        },
        {
            title: `Privacy Policy Updates`,
            blocks: [
                {
                    type: 'p',
                    text: `This Privacy Policy may be updated when necessary to reflect changes in system functionality, business operations, data processing practices, or applicable legal requirements.`,
                },
                {
                    type: 'p',
                    text: `Users shall be informed of significant changes through appropriate system announcements or other available communication channels.`,
                },
                { type: 'p', text: `The updated policy shall indicate its effective date and last revision date.` },
            ],
        },
        {
            title: `Contact Information and Privacy Concerns`,
            blocks: [
                {
                    type: 'p',
                    text: `For requests involving personal information, privacy rights, corrections, data access, or other privacy-related concerns, users may contact:`,
                },
                { type: 'contact', dpo: true },
                { type: 'p', text: `Users may also contact the National Privacy Commission through its official website:` },
                { type: 'p', text: `https://privacy.gov.ph/` },
            ],
        },
        {
            title: `Acknowledgment`,
            blocks: [
                {
                    type: 'p',
                    text: `By registering for or using E-VenturePro, users acknowledge that they have been informed of the collection and processing of their personal information as described in this Privacy Policy.`,
                },
                {
                    type: 'p',
                    text: `Where consent is the applicable legal basis, users shall be given an appropriate opportunity to provide or withdraw consent in accordance with applicable law.`,
                },
                {
                    type: 'p',
                    text: `GR3AT A's Event Styling Services is committed to respecting the privacy rights of its users and handling personal information responsibly in accordance with the Data Privacy Act of 2012 and other applicable Philippine laws.`,
                },
            ],
        },
    ],
    closing: `By using E-VenturePro, users acknowledge that they have been informed about the collection and processing of their personal information as described in this Privacy Policy.`,
};
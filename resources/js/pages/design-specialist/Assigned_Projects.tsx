import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import DesignSpecialistLayout from '@/layouts/design-specialist-layout';

/* ---------- props sent by DesignSpecialist\ProjectController ---------- */

type DesignStateKey =
    | 'new'
    | 'pm_review'
    | 'owner_review'
    | 'customer_review'
    | 'revision_pm'
    | 'revision_owner'
    | 'revision_customer'
    | 'approved'
    | 'closed';

type DesignState = {
    key: DesignStateKey;
    label: string;
    by: string | null;
    remarks: string | null;
};

type ProjectSummary = {
    id: number;
    code: string;
    name: string;
    customer: string;
    eventDate: string;
    assignedAt: string | null;
    version: number | null;
    state: DesignState;
};

type FileLink = { name: string; url: string; category?: string; type?: string };

type Review = { decision: 'pending' | 'approved' | 'revision_requested'; remarks: string | null };

type Version = {
    id: number;
    version: number;
    submittedAt: string | null;
    externalLink: string | null;
    total: number;
    items: { name: string; description: string | null; quantity: number; unit: string | null; unitPrice: number }[];
    files: FileLink[];
    reviews: { pm: Review; owner: Review; customer: Review };
};

type ProjectDetail = ProjectSummary & {
    endDate: string;
    eventType: string;
    venue: string | null;
    guests: number | null;
    budget: string;
    description: string;
    projectManager: string | null;
    services: { name: string; quantity: number }[];
    consultation: { summary: string; additionalNotes: string | null } | null;
    siteAssessment: { findings: string | null; files: FileLink[] } | null;
    references: FileLink[];
    canSubmit: boolean;
    nextVersion: number;
    versions: Version[];
};

type Props = {
    projects?: ProjectSummary[];
    project?: ProjectDetail | null;
};

/* ---------- helpers ---------- */

const peso = (amount: number) =>
    `₱${amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const date = (value: string | null | undefined) => {
    if (!value) return '—';
    const d = new Date(value);
    return Number.isNaN(d.getTime())
        ? value
        : d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' });
};

const BADGE: Record<DesignStateKey, string> = {
    new: 'bg-blue-100 text-blue-700',
    pm_review: 'bg-purple-100 text-purple-700',
    owner_review: 'bg-purple-100 text-purple-700',
    customer_review: 'bg-purple-100 text-purple-700',
    revision_pm: 'bg-orange-100 text-orange-700',
    revision_owner: 'bg-orange-100 text-orange-700',
    revision_customer: 'bg-orange-100 text-orange-700',
    approved: 'bg-green-100 text-green-700',
    closed: 'bg-neutral-100 text-neutral-600',
};

const DECISION_LABEL: Record<Review['decision'], string> = {
    pending: 'Pending',
    approved: 'Approved',
    revision_requested: 'Returned',
};

const CATEGORY_LABEL: Record<string, string> = {
    design_2d: '2D design',
    visualization_3d: '3D visualization',
    other: 'Other',
};

/** The review steps, in order, with how far this project has gone. */
function workflow(state: DesignStateKey) {
    const order: DesignStateKey[] = ['new', 'pm_review', 'owner_review', 'customer_review', 'approved'];
    const revisionAt: Partial<Record<DesignStateKey, number>> = { revision_pm: 1, revision_owner: 2, revision_customer: 3 };
    const current = revisionAt[state] ?? Math.max(0, order.indexOf(state));
    const labels = ['2D proposal + quotation', 'Project Manager review', 'Owner review', 'Customer review', 'Approved'];

    return labels.map((label, i) => ({
        label,
        status:
            state === 'approved' || i < current
                ? 'completed'
                : i === current
                  ? revisionAt[state] !== undefined ? 'returned' : 'active'
                  : 'pending',
    }));
}

const inputClass = 'w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-xs';

/* ---------- list ---------- */

function ProjectList({ projects }: { projects: ProjectSummary[] }) {
    return (
        <section className="rounded-xl border border-neutral-200 bg-white p-4">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-base font-bold text-ink">Assigned Projects</h1>
                    <p className="mt-1 text-xs text-neutral-500">Projects the Project Manager assigned to you.</p>
                </div>
                <span className="rounded-full bg-neutral-100 px-3 py-1 text-xs text-neutral-600">
                    {projects.length} {projects.length === 1 ? 'Project' : 'Projects'}
                </span>
            </div>

            <div className="overflow-x-auto">
                <table className="w-full text-left">
                    <thead>
                        <tr className="border-b border-neutral-100 bg-neutral-50">
                            <th className="px-4 py-3 text-xs font-semibold text-neutral-500">Project</th>
                            <th className="px-4 py-3 text-xs font-semibold text-neutral-500">Customer</th>
                            <th className="px-4 py-3 text-xs font-semibold text-neutral-500">Event date</th>
                            <th className="px-4 py-3 text-xs font-semibold text-neutral-500">Version</th>
                            <th className="px-4 py-3 text-xs font-semibold text-neutral-500">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {projects.map((p) => (
                            <tr key={p.id} className="border-b border-neutral-100 last:border-0 hover:bg-neutral-50">
                                <td className="px-4 py-4">
                                    <Link
                                        href={`/design-specialist/projects/${p.id}`}
                                        className="text-sm font-semibold text-ink hover:text-purple-800 hover:underline"
                                    >
                                        {p.name}
                                    </Link>
                                    <p className="mt-1 text-[10px] text-neutral-500">{p.code}</p>
                                </td>
                                <td className="px-4 py-4 text-xs text-neutral-600">{p.customer}</td>
                                <td className="px-4 py-4 text-xs text-neutral-600">{date(p.eventDate)}</td>
                                <td className="px-4 py-4 text-xs text-neutral-600">{p.version ? `v${p.version}` : '—'}</td>
                                <td className="px-4 py-4">
                                    <span className={`inline-flex rounded-full px-3 py-1 text-[10px] font-semibold ${BADGE[p.state.key]}`}>
                                        {p.state.label}
                                    </span>
                                </td>
                            </tr>
                        ))}
                        {projects.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-4 py-8 text-center text-xs text-neutral-400">
                                    No assigned projects yet. Projects appear here once the Project Manager assigns you.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/* ---------- submit form (backlog #23) ---------- */

type Line = { key: number; name: string; description: string; quantity: string; unit: string; unitPrice: string };

const blankLine = (key: number): Line => ({ key, name: '', description: '', quantity: '1', unit: '', unitPrice: '' });

function SubmitForm({ project }: { project: ProjectDetail }) {
    // A revision starts from the previous version's quotation.
    const previous = project.versions[0];
    const [lines, setLines] = useState<Line[]>(
        previous && previous.items.length > 0
            ? previous.items.map((item, i) => ({
                  key: i,
                  name: item.name,
                  description: item.description ?? '',
                  quantity: String(item.quantity),
                  unit: item.unit ?? '',
                  unitPrice: String(item.unitPrice),
              }))
            : [blankLine(0)],
    );
    const [design2d, setDesign2d] = useState<File[]>([]);
    const [visualization3d, setVisualization3d] = useState<File[]>([]);
    const [otherFiles, setOtherFiles] = useState<File[]>([]);
    const [externalLink, setExternalLink] = useState(previous?.externalLink ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const total = lines.reduce((sum, l) => sum + (Number(l.quantity) || 0) * (Number(l.unitPrice) || 0), 0);
    const update = (key: number, field: keyof Line, value: string) =>
        setLines((prev) => prev.map((l) => (l.key === key ? { ...l, [field]: value } : l)));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        router.post(
            `/design-specialist/projects/${project.id}/design-proposals`,
            {
                design2d,
                visualization3d,
                otherFiles,
                externalLink,
                items: lines.map(({ name, description, quantity, unit, unitPrice }) => ({
                    name,
                    description,
                    quantity,
                    unit,
                    unitPrice,
                })),
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (errs) => setErrors(errs as Record<string, string>),
                onFinish: () => setProcessing(false),
            },
        );
    };

    // Laravel sends errors like "items.0.name"; show the first one per group.
    const firstError = (prefix: string) =>
        Object.entries(errors).find(([k]) => k === prefix || k.startsWith(`${prefix}.`))?.[1];

    const fileInput = (label: string, files: File[], set: (f: File[]) => void, field: string, required = false) => (
        <label className="block">
            <span className="text-[11px] font-semibold text-ink">
                {label} {required && <span className="text-red-600">*</span>}
            </span>
            <input
                type="file"
                multiple
                accept=".pdf,.jpg,.jpeg,.png,.webp"
                onChange={(e) => set(Array.from(e.target.files ?? []))}
                className="mt-1 block w-full text-xs file:mr-3 file:rounded-md file:border-0 file:bg-purple-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-purple-900"
            />
            {files.length > 0 && <p className="mt-1 text-[10px] text-neutral-500">{files.map((f) => f.name).join(', ')}</p>}
            {firstError(field) && <p className="mt-1 text-[10px] text-red-600">{firstError(field)}</p>}
        </label>
    );

    return (
        <form onSubmit={submit} className="rounded-xl border border-purple-200 bg-white p-4">
            <h2 className="text-sm font-bold text-ink">Submit version {project.nextVersion}</h2>
            <p className="mt-1 text-[11px] text-neutral-500">
                Upload the design and the quotation. It goes to the Project Manager, then the Owner, then the customer.
            </p>

            {project.state.remarks && (
                <div className="mt-3 rounded-lg border border-orange-200 bg-orange-50 p-3">
                    <p className="text-[11px] font-semibold text-orange-800">Revision requested by {project.state.by}</p>
                    <p className="mt-1 whitespace-pre-line text-[11px] text-neutral-700">{project.state.remarks}</p>
                </div>
            )}

            <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
                {fileInput('2D design', design2d, setDesign2d, 'design2d', true)}
                {fileInput('3D visualization', visualization3d, setVisualization3d, 'visualization3d')}
                {fileInput('Other files', otherFiles, setOtherFiles, 'otherFiles')}
            </div>

            <label className="mt-4 block">
                <span className="text-[11px] font-semibold text-ink">External link (optional, e.g. Canva or Drive)</span>
                <input
                    type="url"
                    value={externalLink}
                    onChange={(e) => setExternalLink(e.target.value)}
                    placeholder="https://"
                    className={`mt-1 ${inputClass}`}
                />
                {errors.externalLink && <p className="mt-1 text-[10px] text-red-600">{errors.externalLink}</p>}
            </label>

            <h3 className="mt-5 text-xs font-bold text-ink">Quotation</h3>
            <div className="mt-2 overflow-x-auto">
                <table className="w-full text-left">
                    <thead>
                        <tr className="text-[10px] text-neutral-500">
                            <th className="py-1 pr-2">Item *</th>
                            <th className="py-1 pr-2">Description</th>
                            <th className="w-20 py-1 pr-2">Qty *</th>
                            <th className="w-20 py-1 pr-2">Unit</th>
                            <th className="w-32 py-1 pr-2">Unit price *</th>
                            <th className="w-28 py-1 pr-2 text-right">Subtotal</th>
                            <th className="w-8" />
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((l) => (
                            <tr key={l.key}>
                                <td className="py-1 pr-2">
                                    <input value={l.name} onChange={(e) => update(l.key, 'name', e.target.value)} maxLength={150} className={inputClass} />
                                </td>
                                <td className="py-1 pr-2">
                                    <input value={l.description} onChange={(e) => update(l.key, 'description', e.target.value)} maxLength={255} className={inputClass} />
                                </td>
                                <td className="py-1 pr-2">
                                    <input type="number" min={1} value={l.quantity} onChange={(e) => update(l.key, 'quantity', e.target.value)} className={inputClass} />
                                </td>
                                <td className="py-1 pr-2">
                                    <input value={l.unit} onChange={(e) => update(l.key, 'unit', e.target.value)} maxLength={20} placeholder="pcs" className={inputClass} />
                                </td>
                                <td className="py-1 pr-2">
                                    <input type="number" min={0} step="0.01" value={l.unitPrice} onChange={(e) => update(l.key, 'unitPrice', e.target.value)} className={inputClass} />
                                </td>
                                <td className="py-1 pr-2 text-right text-xs text-neutral-700">
                                    {peso((Number(l.quantity) || 0) * (Number(l.unitPrice) || 0))}
                                </td>
                                <td className="py-1 text-right">
                                    <button
                                        type="button"
                                        disabled={lines.length === 1}
                                        onClick={() => setLines((prev) => prev.filter((x) => x.key !== l.key))}
                                        className="text-xs text-neutral-400 hover:text-red-600 disabled:opacity-30"
                                        aria-label="Remove line"
                                    >
                                        ✕
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {firstError('items') && <p className="mt-1 text-[10px] text-red-600">{firstError('items')}</p>}

            <div className="mt-2 flex items-center justify-between">
                <button
                    type="button"
                    onClick={() => setLines((prev) => [...prev, blankLine(Math.max(...prev.map((x) => x.key)) + 1)])}
                    className="text-xs font-semibold text-purple-800 hover:underline"
                >
                    + Add line
                </button>
                <p className="text-xs font-bold text-ink">Total {peso(total)}</p>
            </div>

            {errors.proposal && <p className="mt-3 text-xs text-red-600">{errors.proposal}</p>}

            <div className="mt-4 flex justify-end">
                <button
                    type="submit"
                    disabled={processing}
                    className="rounded-lg bg-purple-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-purple-800 disabled:cursor-not-allowed disabled:bg-neutral-400"
                >
                    {processing ? 'Submitting…' : `↑ Submit version ${project.nextVersion}`}
                </button>
            </div>
        </form>
    );
}

/* ---------- detail ---------- */

function Detail({ project }: { project: ProjectDetail }) {
    const steps = workflow(project.state.key);

    return (
        <>
            <Link href="/design-specialist/projects" className="w-fit text-xs font-medium text-purple-800 hover:underline">
                ← Back to Assigned Projects
            </Link>

            <header>
                <p className="text-xs text-neutral-500">Assigned Projects / {project.code}</p>
                <div className="mt-2 flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-bold text-ink">{project.name}</h1>
                    <span className={`rounded-full px-2 py-1 text-[10px] font-semibold ${BADGE[project.state.key]}`}>
                        {project.state.label}
                    </span>
                </div>
                <p className="mt-1 text-[11px] text-neutral-500">
                    Assigned by {project.projectManager ?? 'the Project Manager'} on {date(project.assignedAt)} · Customer: {project.customer}
                </p>
            </header>

            <section className="rounded-xl border border-neutral-200 bg-white p-4">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    {steps.map((step) => (
                        <div key={step.label}>
                            <div
                                className={`mb-2 h-1 rounded-full ${
                                    step.status === 'completed'
                                        ? 'bg-purple-900'
                                        : step.status === 'active'
                                          ? 'bg-purple-400'
                                          : step.status === 'returned'
                                            ? 'bg-orange-500'
                                            : 'bg-neutral-200'
                                }`}
                            />
                            <p className="text-[11px] font-semibold text-ink">{step.label}</p>
                            <p className="mt-1 text-[10px] capitalize text-neutral-500">{step.status}</p>
                        </div>
                    ))}
                </div>
            </section>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
                <div className="flex flex-col gap-4 xl:col-span-8">
                    {project.canSubmit ? (
                        <SubmitForm key={project.nextVersion} project={project} />
                    ) : (
                        <div className="rounded-xl border border-neutral-200 bg-neutral-50 p-4 text-xs text-neutral-600">
                            {project.state.key === 'approved'
                                ? 'The customer approved the design. No more versions are needed.'
                                : `Version ${project.version ?? ''} is in ${project.state.label.toLowerCase()}. You can submit a new version if it is returned.`}
                        </div>
                    )}

                    <section className="rounded-xl border border-neutral-200 bg-white p-4">
                        <h2 className="text-sm font-bold text-ink">Submitted versions</h2>
                        {project.versions.length === 0 && <p className="mt-2 text-xs text-neutral-400">Nothing submitted yet.</p>}
                        <div className="mt-3 flex flex-col gap-3">
                            {project.versions.map((v) => (
                                <div key={v.id} className="rounded-lg border border-neutral-100 p-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-xs font-bold text-ink">
                                            Version {v.version} · {date(v.submittedAt)}
                                        </p>
                                        <p className="text-xs font-semibold text-ink">{peso(v.total)}</p>
                                    </div>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        {v.files.map((f) => (
                                            <a key={f.url} href={f.url} target="_blank" rel="noreferrer" className="rounded-md bg-neutral-100 px-2 py-1 text-[10px] text-purple-900 hover:underline">
                                                {CATEGORY_LABEL[f.category ?? 'other']}: {f.name}
                                            </a>
                                        ))}
                                        {v.externalLink && (
                                            <a href={v.externalLink} target="_blank" rel="noreferrer" className="rounded-md bg-neutral-100 px-2 py-1 text-[10px] text-purple-900 hover:underline">
                                                External link
                                            </a>
                                        )}
                                    </div>
                                    <div className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                        {(['pm', 'owner', 'customer'] as const).map((who) => (
                                            <div key={who} className="rounded-md bg-neutral-50 p-2">
                                                <p className="text-[10px] text-neutral-400">
                                                    {who === 'pm' ? 'Project Manager' : who === 'owner' ? 'Owner' : 'Customer'}
                                                </p>
                                                <p className="text-[11px] font-semibold text-ink">{DECISION_LABEL[v.reviews[who].decision]}</p>
                                                {v.reviews[who].remarks && (
                                                    <p className="mt-1 whitespace-pre-line text-[10px] text-neutral-600">{v.reviews[who].remarks}</p>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                </div>

                <aside className="flex flex-col gap-4 xl:col-span-4">
                    <section className="rounded-xl border border-neutral-200 bg-white p-4">
                        <h2 className="text-sm font-bold text-ink">Project details</h2>
                        <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 text-xs">
                            {[
                                ['Event type', project.eventType],
                                ['Event date', project.endDate !== project.eventDate ? `${date(project.eventDate)} – ${date(project.endDate)}` : date(project.eventDate)],
                                ['Venue', project.venue ?? '—'],
                                ['Guests', project.guests ?? '—'],
                                ['Budget', project.budget],
                            ].map(([label, value]) => (
                                <div key={String(label)}>
                                    <dt className="text-[10px] text-neutral-400">{label}</dt>
                                    <dd className="font-medium text-ink">{value}</dd>
                                </div>
                            ))}
                        </dl>
                        {project.services.length > 0 && (
                            <>
                                <p className="mt-3 text-[10px] text-neutral-400">Services</p>
                                <ul className="mt-1 list-disc pl-4 text-xs text-neutral-700">
                                    {project.services.map((s, i) => (
                                        <li key={i}>
                                            {s.name} × {s.quantity}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                        {project.description && (
                            <p className="mt-3 whitespace-pre-line rounded-lg bg-neutral-50 p-3 text-[11px] text-neutral-600">{project.description}</p>
                        )}
                    </section>

                    <section className="rounded-xl border border-neutral-200 bg-white p-4">
                        <h2 className="text-sm font-bold text-ink">Consultation outcome</h2>
                        <p className="mt-2 whitespace-pre-line text-[11px] text-neutral-600">
                            {project.consultation?.summary || 'No consultation notes recorded.'}
                        </p>
                        {project.consultation?.additionalNotes && (
                            <p className="mt-2 whitespace-pre-line text-[11px] text-neutral-600">{project.consultation.additionalNotes}</p>
                        )}
                    </section>

                    <section className="rounded-xl border border-neutral-200 bg-white p-4">
                        <h2 className="text-sm font-bold text-ink">Site assessment</h2>
                        <p className="mt-2 whitespace-pre-line text-[11px] text-neutral-600">
                            {project.siteAssessment?.findings || 'No site assessment recorded.'}
                        </p>
                        <FileList files={project.siteAssessment?.files ?? []} />
                    </section>

                    <section className="rounded-xl border border-neutral-200 bg-white p-4">
                        <h2 className="text-sm font-bold text-ink">Customer references</h2>
                        {project.references.length === 0 && <p className="mt-2 text-[11px] text-neutral-400">No files attached.</p>}
                        <FileList files={project.references} />
                    </section>
                </aside>
            </div>
        </>
    );
}

function FileList({ files }: { files: FileLink[] }) {
    if (files.length === 0) return null;

    return (
        <ul className="mt-2 flex flex-col gap-1">
            {files.map((f) => (
                <li key={f.url}>
                    <a href={f.url} target="_blank" rel="noreferrer" className="text-[11px] text-purple-900 hover:underline">
                        {f.name}
                    </a>
                </li>
            ))}
        </ul>
    );
}

/* ---------- page ---------- */

export default function AssignedProjects({ projects = [], project = null }: Props) {
    return (
        <>
            <Head title={project ? project.name : 'Assigned Projects'} />
            <main className="flex flex-col gap-4 p-6">{project ? <Detail project={project} /> : <ProjectList projects={projects} />}</main>
        </>
    );
}

AssignedProjects.layout = (page: ReactNode) => <DesignSpecialistLayout>{page}</DesignSpecialistLayout>;
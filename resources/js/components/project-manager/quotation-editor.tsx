import { Plus, Trash2 } from 'lucide-react';
import { Fragment } from 'react';
import { OutlineButton, cx, inputClass } from '@/components/dashboard/ui';
import { peso } from '@/components/project-manager/request-details';
import { QUOTATION_SECTIONS, quotationSubtotal, quotationTotal, sectionItems, sectionOf } from '@/data/project-manager/projects';
import type { Project, Quotation, QuotationItem, QuotationSection } from '@/data/project-manager/projects';

/*
 * The quotation the Project Manager finalizes for the design proposal, in two parts:
 *  - Design and decor: the Design Specialist's lines, which the PM can adjust;
 *  - Logistics and venue: the setup costs the PM adds from the ocular visit, measured by
 *    lot, hour, pax or trip (ingress/egress fee, setup crew, trucking, overtime). It may be
 *    empty. Quick-add buttons fill in the item and its unit; the PM types the quantity and price.
 * Every line needs a description, a quantity and a price before the proposal can be approved.
 * Laptops show a table; phones show each line as a stacked card.
 */

/** Problems found in one quotation line, by field. */
export type ItemErrors = Partial<Record<'description' | 'quantity' | 'unitPrice', string>>;

export type QuotationErrors = {
    items: Record<string, ItemErrors>; // keyed by the line's id
    discount?: string;
    general?: string; // e.g. "Add at least one line"
};

const newId = () => `item-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;

/**
 * Starts the quotation from the customer's request: each selected service (per-guest services
 * use the guest count) and each layout asset the designer used. Assets have no preset price,
 * so their price starts empty and must be filled in.
 */
export function initialQuotation(project: Project): Quotation {
    if (project.designProposal?.quotation) return project.designProposal.quotation;

    const services: QuotationItem[] = project.services.map((s) => ({
        id: `service-${s.id}`,
        section: 'decor',
        description: s.unit === 'pax' ? `${s.name} (per guest)` : s.name,
        quantity: s.unit === 'pax' ? (project.guests ?? 1) : 1,
        unit: s.unit === 'pax' ? 'pax' : null,
        unitPrice: s.price,
    }));

    const assets: QuotationItem[] = project.assets.map((a) => ({
        id: `asset-${a.id}`,
        section: 'decor',
        description: `${a.name} (layout asset)`,
        quantity: 1,
        unit: null,
        unitPrice: 0,
    }));

    return { items: [...services, ...assets], discount: 0 };
}

/** Finds missing or invalid pricing information. Empty result = complete. */
export function validateQuotation(q: Quotation): QuotationErrors {
    const errors: QuotationErrors = { items: {} };

    if (q.items.length === 0) errors.general = 'Add at least one line to the quotation.';
    else if (sectionItems(q.items, 'decor').length === 0) errors.general = 'Design and decor needs at least one line.';

    q.items.forEach((item) => {
        const e: ItemErrors = {};
        if (!item.description.trim()) e.description = 'Describe this line.';
        if (!Number.isInteger(item.quantity) || item.quantity < 1) e.quantity = 'At least 1.';
        if (!(item.unitPrice > 0)) e.unitPrice = 'Enter a price.';
        if (Object.keys(e).length) errors.items[item.id] = e;
    });

    if (q.discount < 0) errors.discount = 'The discount cannot be negative.';
    else if (q.items.length > 0 && q.discount >= quotationSubtotal(q)) errors.discount = 'The discount must be less than the subtotal.';

    return errors;
}

export const hasQuotationErrors = (e: QuotationErrors) => Boolean(e.general || e.discount || Object.keys(e.items).length);

/** Turns a number input's text into a number; empty or invalid text becomes 0 (and is then caught by validation). */
const toNumber = (value: string) => (value.trim() === '' || Number.isNaN(Number(value)) ? 0 : Number(value));

/** Unit suggestions per section (the unit stays free text). */
const UNIT_SUGGESTIONS: Record<QuotationSection, string[]> = {
    decor: ['pc', 'set', 'pax', 'lot'],
    logistics: ['lot', 'hour', 'pax', 'trip', 'day'],
};

/** Quick add for Logistics and venue: the item and its unit; the PM fills in the quantity and price. */
const LOGISTICS_PRESETS: { label: string; description: string; unit: string }[] = [
    { label: 'Ingress/egress fee', description: 'Venue ingress/egress fee', unit: 'lot' },
    { label: 'Setup crew', description: 'Setup and teardown crew', unit: 'pax' },
    { label: 'Trucking', description: 'Trucking', unit: 'trip' },
    { label: 'Overtime', description: 'Ingress/egress overtime', unit: 'hour' },
];

const COLUMNS = 'sm:grid-cols-[minmax(0,1fr)_5.5rem_6.5rem_8rem_7.5rem_2.5rem]';

type Props = {
    quotation: Quotation;
    errors: QuotationErrors;
    onChange: (quotation: Quotation) => void;
    /** Real data: there is no discount (no column, decided with the user). */
    noDiscount?: boolean;
};

/** Editable quotation, in its two sections. */
export default function QuotationEditor({ quotation, errors, onChange, noDiscount = false }: Props) {
    const updateItem = (id: string, changes: Partial<QuotationItem>) =>
        onChange({ ...quotation, items: quotation.items.map((item) => (item.id === id ? { ...item, ...changes } : item)) });

    const removeItem = (id: string) => onChange({ ...quotation, items: quotation.items.filter((item) => item.id !== id) });

    // A new line goes at the end of its own section, so Design and decor stays first.
    const addItem = (section: QuotationSection, preset?: { description: string; unit: string }) => {
        const line: QuotationItem = {
            id: newId(),
            section,
            description: preset?.description ?? '',
            quantity: 1,
            unit: preset?.unit ?? null,
            unitPrice: 0,
        };
        const decor = sectionItems(quotation.items, 'decor');
        const logistics = sectionItems(quotation.items, 'logistics');
        onChange({ ...quotation, items: section === 'decor' ? [...decor, line, ...logistics] : [...decor, ...logistics, line] });
    };

    const subtotal = quotationSubtotal(quotation);

    return (
        <div className="grid gap-5">
            {QUOTATION_SECTIONS.map(({ key, label }, index) => {
                const items = sectionItems(quotation.items, key);
                const sectionTotal = items.reduce((sum, item) => sum + item.quantity * item.unitPrice, 0);

                return (
                    <section key={key} aria-label={label} className="grid gap-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <h4 className="font-bold text-ink">
                                {index + 1} · {label}
                            </h4>
                            <span
                                className={cx(
                                    'rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                    key === 'decor' ? 'bg-blue-50 text-blue-800' : 'bg-gold/15 text-gold-dark',
                                )}
                            >
                                {key === 'decor' ? 'From the Design Specialist' : 'Added by you'}
                            </span>
                        </div>
                        {key === 'logistics' && (
                            <p className="-mt-1 text-xs text-ink-soft">
                                Setup costs from the ocular visit, such as the venue&apos;s ingress/egress fee. Leave it empty when there are none.
                            </p>
                        )}
                        {key === 'logistics' && items.some((i) => i.id.startsWith('carried-')) && (
                            <p className="-mt-1 rounded-lg bg-gold/10 px-3 py-2 text-xs text-gold-dark">
                                Carried over from the last version you approved. Check the amounts before approving.
                            </p>
                        )}

                        {items.length > 0 && (
                            <>
                                {/* Column labels, laptops and tablets only */}
                                <div className={cx('hidden gap-2 text-xs font-medium text-ink-soft uppercase sm:grid', COLUMNS)}>
                                    <span>Description</span>
                                    <span>Qty</span>
                                    <span>Unit</span>
                                    <span>Unit price (₱)</span>
                                    <span className="text-right">Amount</span>
                                    <span />
                                </div>
                                <ul className="grid gap-2 sm:gap-1.5">
                                    {items.map((item) => (
                                        <Line
                                            key={item.id}
                                            item={item}
                                            errors={errors.items[item.id] ?? {}}
                                            onChange={(c) => updateItem(item.id, c)}
                                            onRemove={() => removeItem(item.id)}
                                        />
                                    ))}
                                </ul>
                            </>
                        )}

                        <div className="flex flex-wrap items-center gap-2">
                            <OutlineButton onClick={() => addItem(key)}>
                                <Plus className="size-4" /> Add line
                            </OutlineButton>
                            {key === 'logistics' && (
                                <>
                                    <span className="text-xs text-ink-soft">Quick add:</span>
                                    {LOGISTICS_PRESETS.map((p) => (
                                        <button
                                            key={p.label}
                                            type="button"
                                            onClick={() => addItem('logistics', p)}
                                            className="rounded-full border border-gold/40 bg-gold/5 px-3 py-1 text-xs font-semibold text-gold-dark hover:bg-gold/15"
                                        >
                                            + {p.label}
                                        </button>
                                    ))}
                                </>
                            )}
                        </div>

                        <div className="ml-auto flex w-full max-w-sm justify-between border-t border-black/10 pt-2 text-sm text-ink-soft">
                            <span>{label} subtotal</span>
                            <span className="font-semibold text-ink">{peso(sectionTotal)}</span>
                        </div>
                    </section>
                );
            })}

            {errors.general && <p className="text-sm text-red-600">{errors.general}</p>}

            {/* Totals */}
            <div className="ml-auto grid w-full max-w-sm gap-2 border-t-2 border-black/20 pt-3 text-sm">
                {!noDiscount && (
                    <>
                        <div className="flex justify-between text-ink">
                            <span>Subtotal</span>
                            <span>{peso(subtotal)}</span>
                        </div>
                        <div className="flex items-center justify-between gap-3 text-ink">
                            <label htmlFor="q-discount">Discount (₱)</label>
                            <input
                                id="q-discount"
                                type="number"
                                min={0}
                                step="0.01"
                                value={quotation.discount || ''}
                                placeholder="0"
                                onChange={(ev) => onChange({ ...quotation, discount: toNumber(ev.target.value) })}
                                className={cx(inputClass, 'w-36 text-right', errors.discount && 'border-red-500')}
                            />
                        </div>
                    </>
                )}
                {errors.discount && <p className="text-right text-xs text-red-600">{errors.discount}</p>}
                <div className="flex justify-between text-base font-bold text-ink">
                    <span>Total</span>
                    <span>{peso(quotationTotal(quotation))}</span>
                </div>
            </div>

            {QUOTATION_SECTIONS.map(({ key }) => (
                <datalist key={key} id={`quotation-units-${key}`}>
                    {UNIT_SUGGESTIONS[key].map((u) => (
                        <option key={u} value={u} />
                    ))}
                </datalist>
            ))}
        </div>
    );
}

/** One editable line. */
function Line({
    item,
    errors: e,
    onChange,
    onRemove,
}: {
    item: QuotationItem;
    errors: ItemErrors;
    onChange: (c: Partial<QuotationItem>) => void;
    onRemove: () => void;
}) {
    return (
        <li className={cx('grid grid-cols-3 gap-2 rounded-xl border border-black/10 p-3 sm:items-start sm:rounded-none sm:border-0 sm:p-0', COLUMNS)}>
            <div className="col-span-3 sm:col-span-1">
                <input
                    aria-label="Description"
                    value={item.description}
                    onChange={(ev) => onChange({ description: ev.target.value })}
                    placeholder={sectionOf(item) === 'logistics' ? 'Venue ingress/egress fee' : 'Fresh flower arch'}
                    className={cx(inputClass, e.description && 'border-red-500')}
                />
                {e.description && <p className="mt-1 text-xs text-red-600">{e.description}</p>}
            </div>
            <div>
                <span className="mb-0.5 block text-[11px] text-ink-soft sm:hidden">Qty</span>
                <input
                    aria-label="Quantity"
                    type="number"
                    inputMode="numeric"
                    min={1}
                    step={1}
                    value={item.quantity || ''}
                    onChange={(ev) => onChange({ quantity: toNumber(ev.target.value) })}
                    className={cx(inputClass, e.quantity && 'border-red-500')}
                />
                {e.quantity && <p className="mt-1 text-xs text-red-600">{e.quantity}</p>}
            </div>
            <div>
                <span className="mb-0.5 block text-[11px] text-ink-soft sm:hidden">Unit</span>
                <input
                    aria-label="Unit"
                    list={`quotation-units-${sectionOf(item)}`}
                    maxLength={20}
                    value={item.unit ?? ''}
                    placeholder={sectionOf(item) === 'logistics' ? 'lot' : 'pc'}
                    onChange={(ev) => onChange({ unit: ev.target.value })}
                    className={inputClass}
                />
            </div>
            <div>
                <span className="mb-0.5 block text-[11px] text-ink-soft sm:hidden">Unit price (₱)</span>
                <input
                    aria-label="Unit price"
                    type="number"
                    inputMode="decimal"
                    min={0}
                    step="0.01"
                    value={item.unitPrice || ''}
                    placeholder="0"
                    onChange={(ev) => onChange({ unitPrice: toNumber(ev.target.value) })}
                    className={cx(inputClass, e.unitPrice && 'border-red-500')}
                />
                {e.unitPrice && <p className="mt-1 text-xs text-red-600">{e.unitPrice}</p>}
            </div>
            <span className="col-span-2 self-center text-sm font-semibold text-ink sm:col-span-1 sm:pt-2 sm:text-right">
                {peso(item.quantity * item.unitPrice)}
            </span>
            <button
                type="button"
                onClick={onRemove}
                aria-label={`Remove ${item.description || 'this line'}`}
                className="inline-flex items-center justify-end gap-1 justify-self-end rounded p-1 text-xs text-ink-soft hover:bg-black/5 hover:text-red-600 sm:mt-1"
            >
                <Trash2 className="size-4" />
                <span className="sm:hidden">Remove</span>
            </button>
        </li>
    );
}

/** "2 trips", "1 lot", or just the number when there is no unit. */
export const quantityWithUnit = (quantity: number, unit?: string | null) => (unit ? `${quantity} ${unit}` : String(quantity));

/** Read-only view of a finalized quotation, in its two sections (an empty section is left out). */
export function QuotationSummary({ quotation }: { quotation: Quotation }) {
    const sections = QUOTATION_SECTIONS.map((s) => ({ ...s, items: sectionItems(quotation.items, s.key) })).filter((s) => s.items.length > 0);
    const grouped = sections.length > 1;

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[480px] text-sm">
                <thead className="text-xs text-ink-soft uppercase">
                    <tr>
                        <th className="pb-2 text-left font-medium">Description</th>
                        <th className="pb-2 text-right font-medium">Qty</th>
                        <th className="pb-2 text-right font-medium">Unit price</th>
                        <th className="pb-2 text-right font-medium">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    {sections.map((s) => (
                        <Fragment key={s.key}>
                            {grouped && (
                                <tr>
                                    <th colSpan={4} className="pt-3 pb-1 text-left text-xs font-bold tracking-wide text-gold-dark uppercase">
                                        {s.label}
                                    </th>
                                </tr>
                            )}
                            {s.items.map((item) => (
                                <tr key={item.id} className="border-t border-black/10">
                                    <td className="py-2 text-ink">{item.description}</td>
                                    <td className="py-2 text-right whitespace-nowrap text-ink">{quantityWithUnit(item.quantity, item.unit)}</td>
                                    <td className="py-2 text-right text-ink">{peso(item.unitPrice)}</td>
                                    <td className="py-2 text-right text-ink">{peso(item.quantity * item.unitPrice)}</td>
                                </tr>
                            ))}
                            {grouped && (
                                <tr className="border-t border-black/10">
                                    <td colSpan={3} className="py-1.5 text-right text-ink-soft">
                                        {s.label} subtotal
                                    </td>
                                    <td className="py-1.5 text-right font-semibold text-ink">
                                        {peso(s.items.reduce((sum, i) => sum + i.quantity * i.unitPrice, 0))}
                                    </td>
                                </tr>
                            )}
                        </Fragment>
                    ))}
                </tbody>
                <tfoot className="text-ink">
                    {quotation.discount > 0 && (
                        <>
                            <tr className="border-t-2 border-black/20">
                                <td colSpan={3} className="pt-2 text-right">
                                    Subtotal
                                </td>
                                <td className="pt-2 text-right">{peso(quotationSubtotal(quotation))}</td>
                            </tr>
                            <tr>
                                <td colSpan={3} className="text-right">
                                    Discount
                                </td>
                                <td className="text-right">−{peso(quotation.discount)}</td>
                            </tr>
                        </>
                    )}
                    <tr className={quotation.discount > 0 ? '' : 'border-t-2 border-black/20'}>
                        <td colSpan={3} className="pt-2 text-right font-bold">
                            Total
                        </td>
                        <td className="pt-2 text-right font-bold">{peso(quotationTotal(quotation))}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}

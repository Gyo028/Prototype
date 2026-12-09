<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quotation line of a design proposal version.
 *
 * @property int $item_id
 * @property int $design_proposal_id
 * @property string $section decor | logistics
 * @property string $item_name
 * @property string|null $description
 * @property int $quantity
 * @property string|null $unit
 * @property string $unit_price
 * @property string $subtotal
 * @property int $sort_order
 */
class DesignProposalItem extends Model
{
    protected $primaryKey = 'item_id';

    public $timestamps = false;

    /** The Design Specialist's design and decor lines. */
    public const SECTION_DECOR = 'decor';

    /** Logistics and venue costs the Project Manager adds when finalizing (ingress/egress fee, crew, trucking). */
    public const SECTION_LOGISTICS = 'logistics';

    public const SECTIONS = [self::SECTION_DECOR, self::SECTION_LOGISTICS];

    /** Section headings, in the order they are shown. */
    public const SECTION_LABELS = [self::SECTION_DECOR => 'Design and decor', self::SECTION_LOGISTICS => 'Logistics and venue'];

    protected $fillable = ['design_proposal_id', 'section', 'item_name', 'description', 'quantity', 'unit', 'unit_price', 'subtotal', 'sort_order'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'sort_order' => 'integer'];
    }

    /** @return BelongsTo<DesignProposal, $this> */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(DesignProposal::class, 'design_proposal_id');
    }
}

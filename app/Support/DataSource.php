<?php

namespace App\Support;

use App\Enums\DataSourceStatus;
use App\Enums\NoticeSeverity;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Lang;
use JsonSerializable;
use OpenApi\Attributes as OA;

/**
 * An outside system that delivers the data of a response, such as the city's Parkleitsystem, and
 * whether it still delivers. API responses carry it as `source` beside `data` and web pages get the
 * same object, so every client warns about outdated data the same way for every such system.
 *
 * The notice texts come from lang/{locale}/data_sources.php: `sources.{id}.outdated` when the
 * source has its own wording, else `default.outdated`.
 */
#[OA\Schema(
    schema: 'DataSource',
    description: 'The outside system the data comes from, and whether it still delivers current data.',
    required: ['id', 'name', 'url', 'contact', 'updated_at', 'outdated_after_seconds', 'status', 'notice'],
    properties: [
        new OA\Property(property: 'id', description: 'The stable identifier of the source. Names and texts may change, this does not.', type: 'string', example: 'moers-parkleitsystem'),
        new OA\Property(property: 'name', description: 'The name of the source for display.', type: 'string', example: 'Parkleitsystem der Stadt Moers'),
        new OA\Property(property: 'url', description: 'The public page of the source.', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'contact', description: 'Who runs the source and can fix it.', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/DataSourceContact')]),
        new OA\Property(property: 'updated_at', description: 'When the source last delivered data, or null before its first delivery.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'outdated_after_seconds', description: 'How long after `updated_at` the data counts as outdated, so clients can also judge responses they cached.', type: 'integer'),
        new OA\Property(property: 'status', description: 'The state of the source when the response was made: `pending` before its first delivery, `ok` while it delivers, `outdated` once it has not delivered for `outdated_after_seconds`. Treat values added later as not `ok`.', type: 'string', enum: [DataSourceStatus::Pending, DataSourceStatus::Ok, DataSourceStatus::Outdated]),
        new OA\Property(property: 'notice', description: 'What to tell people about the state of the source, or null while there is nothing to tell.', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/Notice')]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'DataSourceContact',
    required: ['name', 'email', 'phone'],
    properties: [
        new OA\Property(property: 'name', type: 'string', example: 'Fachdienst Straßen- und Verkehrsplanung'),
        new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
        new OA\Property(property: 'phone', description: 'In international format with separators for display. Keep the plus and the digits to dial it.', type: 'string', example: '+49 2841 201-942', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Notice',
    description: 'A message to show to people, in the language of the response (`Content-Language`).',
    required: ['severity', 'title', 'message'],
    properties: [
        new OA\Property(property: 'severity', description: 'How prominently to show the notice.', type: 'string', enum: [NoticeSeverity::Info, NoticeSeverity::Warning, NoticeSeverity::Critical]),
        new OA\Property(property: 'title', description: 'A short summary as plain text.', type: 'string'),
        new OA\Property(property: 'message', description: 'The explanation as plain text. It adds to the title and does not repeat it.', type: 'string'),
    ],
    type: 'object',
)]
final readonly class DataSource implements JsonSerializable
{
    private const string DISPLAY_TIMEZONE = 'Europe/Berlin';

    public function __construct(
        public string $id,
        public string $name,
        public ?string $url,
        public ?CarbonInterface $updatedAt,
        public int $outdatedAfterSeconds,
        public ?DataSourceContact $contact = null,
    ) {}

    public function status(): DataSourceStatus
    {
        return match (true) {
            $this->updatedAt === null => DataSourceStatus::Pending,
            $this->updatedAt->lt(now()->subSeconds($this->outdatedAfterSeconds)) => DataSourceStatus::Outdated,
            default => DataSourceStatus::Ok,
        };
    }

    public function notice(): ?Notice
    {
        if ($this->status() !== DataSourceStatus::Outdated) {
            return null;
        }

        $lastDelivery = $this->updatedAt->copy()->timezone(self::DISPLAY_TIMEZONE)->locale(app()->getLocale());
        $replacements = ['name' => $this->name, 'date' => $lastDelivery->isoFormat('LL'), 'time' => $lastDelivery->isoFormat('LT')];
        $lines = Lang::has("data_sources.sources.{$this->id}.outdated") ? "data_sources.sources.{$this->id}.outdated" : 'data_sources.default.outdated';

        return new Notice(
            severity: NoticeSeverity::Warning,
            title: __("{$lines}.title", $replacements),
            message: __("{$lines}.message", $replacements),
        );
    }

    /**
     * @return array{id: string, name: string, url: string|null, contact: DataSourceContact|null, updated_at: string|null, outdated_after_seconds: int, status: string, notice: Notice|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'contact' => $this->contact,
            'updated_at' => $this->updatedAt?->toIso8601String(),
            'outdated_after_seconds' => $this->outdatedAfterSeconds,
            'status' => $this->status()->value,
            'notice' => $this->notice(),
        ];
    }
}

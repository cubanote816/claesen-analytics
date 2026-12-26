<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;

/**
 * Equipment types that can receive maintenance requests and work orders.
 *
 * Input accepts a short alias or the current full class name (Claesen-Client already
 * sends and reads class names). Output and storage always use the full class name:
 * there is no morph map, so `maintainable_type` stays the model class.
 */
final class MaintainableType
{
    /** @var array<string, class-string<Model>> */
    public const ALIASES = [
        'luminaire' => Luminaire::class,
        'electrical_board' => ElectricalBoard::class,
        'structure' => Structure::class,
        'terrain' => Terrain::class,
    ];

    /**
     * @return class-string<Model>|null The model class, or null when the value is unknown.
     */
    public static function resolve(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        if (isset(self::ALIASES[$value])) {
            return self::ALIASES[$value];
        }

        return in_array($value, self::ALIASES, true) ? $value : null;
    }

    /** Short alias of an equipment model (`structure`, `terrain`, ...), or null when unsupported. */
    public static function alias(Model $equipment): ?string
    {
        $alias = array_search($equipment::class, self::ALIASES, true);

        return $alias === false ? null : $alias;
    }

    /**
     * Localized display name of an equipment class (for Filament); null when the class is unsupported.
     */
    public static function label(?string $class): ?string
    {
        return match ($class) {
            Luminaire::class => __('fieldops::resource.luminaires.model_label'),
            ElectricalBoard::class => __('fieldops::resource.electrical_boards.model_label'),
            Structure::class => __('fieldops::resource.structures.model_label'),
            Terrain::class => __('fieldops::resource.terrains.model_label'),
            default => null,
        };
    }

    /** @return list<class-string<Model>> */
    public static function classes(): array
    {
        return array_values(self::ALIASES);
    }

    /**
     * Validation rule: rejects values that are neither an alias nor a supported class name.
     */
    public static function rule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (self::resolve($value) === null) {
                $fail(__('fieldops::resource.work_orders.validation.invalid_equipment'));
            }
        };
    }

    /**
     * Archived terrains no longer receive new requests or work orders. Orders that
     * already exist are never touched.
     *
     * @throws ValidationException
     */
    public static function assertAcceptsNewWork(Model $equipment): void
    {
        if ($equipment instanceof Terrain && $equipment->isArchived()) {
            throw ValidationException::withMessages([
                'maintainable_id' => __('fieldops::resource.work_orders.validation.terrain_archived'),
            ]);
        }
    }
}

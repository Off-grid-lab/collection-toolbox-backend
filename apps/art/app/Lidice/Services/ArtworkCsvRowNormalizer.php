<?php

namespace Metafori\Art\Lidice\Services;

use Metafori\Art\Enums\AcquisitionMethod;
use Metafori\Art\Enums\MeasurementType;
use Metafori\Art\Enums\MeasurementUnit;
use Metafori\Art\Enums\Medium;
use Metafori\Art\Enums\ObjectType;
use Metafori\Art\Enums\Technique;
use Metafori\Art\Enums\WorkType;
use Metafori\Art\Support\TranslatableMessage;
use Metafori\Core\Enums\DatePrecision;

class ArtworkCsvRowNormalizer
{
    /**
     * @param  array<string, string|null>  $data
     * @return array<string, mixed>
     */
    public function normalize(array $data): array
    {
        $errors = [];
        $dummyErrors = [];

        $date = $this->creationDate($data['od'] ?? null, $data['do'] ?? null, $errors);

        return [
            'identifier' => \trim((string) $data['inventární číslo']),
            'title' => $this->nullableString($data['název']),
            'dating' => $this->nullableString($data['datace']),
            'creation_date_start' => $date['creation_date_start'],
            'creation_date_end' => $date['creation_date_end'],
            'creation_date_settings' => $date['creation_date_settings'],
            'work_types' => $this->mapList($data['druh'], [
                'grafika' => WorkType::Print->value,
                'obrazy' => WorkType::Painting->value,
                'obraz' => WorkType::Painting->value,
                'malba' => WorkType::Painting->value,
                'kresba' => WorkType::Drawing->value,
                'plastiky' => WorkType::Sculpture->value,
                'plastika' => WorkType::Sculpture->value,
                'užité umění' => WorkType::AppliedArt->value,
                'fotografie' => WorkType::Photograph->value,
                'pozitiv' => WorkType::Photograph->value,
                'pohlednice' => WorkType::Print->value,
            ], 'druh', $errors),
            'object_types' => $this->mapList($data['druh'], [
                'pozitiv' => ObjectType::Positive->value,
                'pohlednice' => ObjectType::Postcard->value,
            ], 'druh', $dummyErrors),
            'mediums' => $this->mapList($data['materiál'], [
                'papír' => Medium::Paper->value,
                'papír polokarton' => Medium::PaperCardboard->value,
                'papír polyester' => Medium::PaperPolyester->value,
                'plátno' => Medium::Canvas->value,
                'překližka' => Medium::Plywood->value,
                'měď' => Medium::Copper->value,
                'lepenka' => Medium::Cardboard->value,
                'karton' => Medium::Paperboard->value,
                'sololit' => Medium::Hardboard->value,
                'vlna' => Medium::Wool->value,
                'plastická (umělá) hmota' => Medium::Plastic->value,
                'bronz' => Medium::Bronze->value,
                'papír s emulzí bromostříbrnou' => Medium::SilverGelatinPaper->value,
                'cín' => Medium::Tin->value,
                'sádra' => Medium::Plaster->value,
            ], 'materiál', $errors),
            'techniques' => $this->mapList($data['technika'], [
                'akryl' => Technique::Acrylic->value,
                'akvarel' => Technique::Watercolor->value,
                'akvatinta' => Technique::Aquatint->value,
                'art-protis' => Technique::ArtProtis->value,
                'barevná fotografie' => Technique::ColorPhotography->value,
                'černobílá fotografie' => Technique::BlackAndWhitePhotography->value,
                'dřevořez' => Technique::Woodcut->value,
                'dřevořez barevný' => Technique::ColorWoodcut->value,
                'dřevoryt (xylografie)' => Technique::WoodEngraving->value,
                'fotografie' => Technique::Photography->value,
                'fotografie černobílá' => Technique::BlackAndWhitePhotography->value,
                'jiná technika' => Technique::Other->value,
                'koláž' => Technique::Collage->value,
                'kombinovaná technika' => Technique::MixedMedia->value,
                'kresba' => Technique::Drawing->value,
                'kresba perem' => Technique::PenDrawing->value,
                'křída' => Technique::Chalk->value,
                'křída černá' => Technique::BlackChalk->value,
                'kvaš' => Technique::Gouache->value,
                'lept' => Technique::Etching->value,
                'lept barevný' => Technique::ColorEtching->value,
                'linoryt' => Technique::Linocut->value,
                'linořez' => Technique::Linocut->value,
                'lití' => Technique::Casting->value,
                'litografie' => Technique::Lithography->value,
                'litografie barevná' => Technique::ColorLithography->value,
                'litografie podtisk' => Technique::LithographyTint->value,
                'olej' => Technique::Oil->value,
                'pastel' => Technique::Pastel->value,
                'reliéf' => Technique::Relief->value,
                'reliéf tepaný' => Technique::HammeredRelief->value,
                'serigrafie' => Technique::Serigraphy->value,
                'sgrafito (proškrabávání)' => Technique::Sgraffito->value,
                'suchá jehla' => Technique::Drypoint->value,
                'tempera' => Technique::Tempera->value,
                'tisk' => Technique::Print->value,
                'tisk barevný' => Technique::ColorPrint->value,
                'tisk materiálový' => Technique::MaterialPrint->value,
                'tisk materiálový kolorovaný' => Technique::ColoredMaterialPrint->value,
                'tkaní gobelin' => Technique::TapestryWeaving->value,
                'tuš' => Technique::Ink->value,
                'tuš barevná' => Technique::ColoredInk->value,
                'tuš kolorování' => Technique::ColoredInkDrawing->value,
                'tuš lavírování' => Technique::InkWash->value,
                'tužka' => Technique::Pencil->value,
                'uhel' => Technique::Charcoal->value,
                'zlacení' => Technique::Gilding->value,
                'odlévání' => Technique::Casting->value,
            ], 'technika', $errors),
            'acquisition_method' => $this->mapOne($data['způsob akvizice'], [
                'dar' => AcquisitionMethod::Donation->value,
                'darování' => AcquisitionMethod::Donation->value,
            ], 'způsob akvizice', $errors),
            ...$this->acquisitionDate($data['rok akvizice'], $errors),
            'measurements' => $this->measurements($data['rozměry'], $errors),
            'authors' => $this->split($data['autor']),
            'collections' => $this->split($data['sbírka']),
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<string, string>  $map
     * @param  list<mixed>  $errors
     * @return list<string>
     */
    private function mapList(?string $value, array $map, string $column, array &$errors): array
    {
        $mapped = [];

        foreach ($this->split($value) as $item) {
            $key = \mb_strtolower($item);

            if (! isset($map[$key])) {
                $errors[] = new TranslatableMessage('art::ui.validation.unknown_value_in_column', ['value' => $item, 'column' => $column]);

                continue;
            }

            $mapped[] = $map[$key];
        }

        return \array_values(\array_unique($mapped));
    }

    /**
     * @param  array<string, string>  $map
     * @param  list<mixed>  $errors
     */
    private function mapOne(?string $value, array $map, string $column, array &$errors): ?string
    {
        $value = $this->nullableString($value);

        if ($value === null) {
            return null;
        }

        $mapped = $map[\mb_strtolower($value)] ?? null;

        if ($mapped === null) {
            $errors[] = new TranslatableMessage('art::ui.validation.unknown_value_in_column', ['value' => $value, 'column' => $column]);
        }

        return $mapped;
    }

    /** @param list<mixed> $errors */
    private function year(?string $value, string $column, array &$errors): ?int
    {
        $value = $this->nullableString($value);

        if ($value === null) {
            return null;
        }

        if (! \preg_match('/^\d{1,4}$/', $value) || (int) $value < 1) {
            $errors[] = new TranslatableMessage('art::ui.validation.invalid_year_in_column', ['year' => $value, 'column' => $column]);

            return null;
        }

        return (int) $value;
    }

    /**
     * @param  list<mixed>  $errors
     * @return array{creation_date_start: ?string, creation_date_end: ?string, creation_date_settings: ?array<string, mixed>}
     */
    private function creationDate(?string $fromValue, ?string $toValue, array &$errors): array
    {
        $fromYear = $this->year($fromValue, 'od', $errors);
        $toYear = $this->year($toValue, 'do', $errors);

        if ($fromYear === null && $toYear === null) {
            return [
                'creation_date_start' => null,
                'creation_date_end' => null,
                'creation_date_settings' => null,
            ];
        }

        if ($fromYear !== null && $toYear !== null) {
            if ($fromYear > $toYear) {
                $errors[] = new TranslatableMessage('art::ui.validation.invalid_year_range', ['from' => $fromYear, 'to' => $toYear]);

                return [
                    'creation_date_start' => null,
                    'creation_date_end' => null,
                    'creation_date_settings' => null,
                ];
            }

            $isRange = $fromYear !== $toYear;

            return [
                'creation_date_start' => \sprintf('%04d-01-01', $fromYear),
                'creation_date_end' => \sprintf('%04d-12-31', $toYear),
                'creation_date_settings' => $isRange ? [
                    'is_range' => true,
                    'start_precision' => DatePrecision::Year->value,
                    'end_precision' => DatePrecision::Year->value,
                ] : [
                    'is_range' => false,
                    'precision' => DatePrecision::Year->value,
                ],
            ];
        }

        if ($fromYear !== null) {
            return [
                'creation_date_start' => \sprintf('%04d-01-01', $fromYear),
                'creation_date_end' => \sprintf('%04d-12-31', $fromYear),
                'creation_date_settings' => [
                    'is_range' => false,
                    'precision' => DatePrecision::Year->value,
                ],
            ];
        }

        return [
            'creation_date_start' => \sprintf('%04d-01-01', $toYear),
            'creation_date_end' => \sprintf('%04d-12-31', $toYear),
            'creation_date_settings' => [
                'is_range' => false,
                'precision' => DatePrecision::Year->value,
            ],
        ];
    }

    /**
     * @param  list<mixed>  $errors
     * @return array<string, mixed>
     */
    private function acquisitionDate(?string $value, array &$errors): array
    {
        $year = $this->year($value, 'rok akvizice', $errors);

        return $year === null
            ? ['acquisition_date_start' => null, 'acquisition_date_end' => null, 'acquisition_date_settings' => null]
            : [
                'acquisition_date_start' => \sprintf('%04d-01-01', $year),
                'acquisition_date_end' => \sprintf('%04d-12-31', $year),
                'acquisition_date_settings' => [
                    'is_range' => false,
                    'precision' => DatePrecision::Year->value,
                ],
            ];
    }

    /**
     * @param  list<mixed>  $errors
     * @return list<array{type: string, value: float, unit: string}>
     */
    private function measurements(?string $value, array &$errors): array
    {
        $typeMap = [
            'v' => MeasurementType::Height->value,
            'v.' => MeasurementType::Height->value,
            'v-cm' => MeasurementType::Height->value,
            'š' => MeasurementType::Width->value,
            'š.' => MeasurementType::Width->value,
            's' => MeasurementType::Width->value,
            's.' => MeasurementType::Width->value,
            'š-cm' => MeasurementType::Width->value,
            'h' => MeasurementType::Depth->value,
            'h.' => MeasurementType::Depth->value,
            'd' => MeasurementType::Height->value,
            'd.' => MeasurementType::Height->value,
            'jiný' => MeasurementType::Other->value,
        ];
        $measurements = [];

        foreach ($this->split($value) as $item) {
            // Explicit abbreviation=value format (e.g. v=50 cm)
            if (\preg_match('/^([^=]+)=\s*(.+)$/u', $item, $matches)) {
                $abbreviation = \mb_strtolower(\trim($matches[1]));

                if (! isset($typeMap[$abbreviation])) {
                    $errors[] = new TranslatableMessage('art::ui.validation.unknown_measurement_type', ['type' => $abbreviation]);

                    continue;
                }

                $parsed = $this->parseNumericMeasurement(\trim($matches[2]));
                if ($parsed === null) {
                    $errors[] = new TranslatableMessage('art::ui.validation.invalid_measurement_value', ['value' => $item]);

                    continue;
                }

                $measurements[] = [
                    'type' => $typeMap[$abbreviation],
                    'value' => $parsed['value'],
                    'unit' => $parsed['unit'],
                ];

                continue;
            }

            // Dimension format: "56,5 x 42,5 cm" or "68 x 90 x 2 cm"
            if (\preg_match('/^([0-9]+(?:[,.][0-9]+)?)\s*x\s*([0-9]+(?:[,.][0-9]+)?)(?:\s*x\s*([0-9]+(?:[,.][0-9]+)?))?\s*(cm|mm|m)?$/ui', $item, $m)) {
                $rawUnit = ! empty($m[4]) ? \mb_strtolower($m[4]) : MeasurementUnit::Cm->value;
                $measurements[] = [
                    'type' => MeasurementType::Height->value,
                    ...$this->normalizeUnitValue($m[1], $rawUnit),
                ];
                $measurements[] = [
                    'type' => MeasurementType::Width->value,
                    ...$this->normalizeUnitValue($m[2], $rawUnit),
                ];
                if (isset($m[3]) && $m[3] !== '') {
                    $measurements[] = [
                        'type' => MeasurementType::Depth->value,
                        ...$this->normalizeUnitValue($m[3], $rawUnit),
                    ];
                }

                continue;
            }

            // Single dimension: "21 cm"
            if (\preg_match('/^([0-9]+(?:[,.][0-9]+)?)\s*(cm|mm|m)$/ui', $item, $m)) {
                $measurements[] = [
                    'type' => MeasurementType::Height->value,
                    ...$this->normalizeUnitValue($m[1], \mb_strtolower($m[2])),
                ];

                continue;
            }

            $errors[] = new TranslatableMessage('art::ui.validation.invalid_measurement_value', ['value' => $item]);
        }

        return $measurements;
    }

    /**
     * @return array{value: float, unit: string}|null
     */
    private function parseNumericMeasurement(string $raw): ?array
    {
        if (! \preg_match('/^([0-9]+(?:[,.][0-9]+)?)\s*(cm|mm|m)?$/ui', $raw, $matches)) {
            return null;
        }

        $rawUnit = ! empty($matches[2]) ? \mb_strtolower($matches[2]) : MeasurementUnit::Cm->value;

        return $this->normalizeUnitValue($matches[1], $rawUnit);
    }

    /**
     * @return array{value: float, unit: string}
     */
    private function normalizeUnitValue(string $number, string $unit): array
    {
        $numericValue = (float) \str_replace(',', '.', $number);

        $valueInCm = match ($unit) {
            'mm' => $numericValue / 10.0,
            'm' => $numericValue * 100.0,
            default => $numericValue,
        };

        return [
            'value' => $valueInCm,
            'unit' => MeasurementUnit::Cm->value,
        ];
    }

    /** @return list<string> */
    private function split(?string $value): array
    {
        return \array_values(\array_filter(\array_map('trim', \explode(';', (string) $value)), fn (string $item): bool => $item !== ''));
    }

    private function nullableString(?string $value): ?string
    {
        $value = \trim((string) $value);

        return $value === '' ? null : $value;
    }
}

<?php

namespace App\Modules\Core\Guidelines;

use Illuminate\Support\Str;

final readonly class GuidelineArticle
{
    /** @param list<GuidelineApplication> $applications */
    public function __construct(
        public string $id,
        public string $documentSlug,
        public string $ref,
        public string $title,
        public string $quote,
        public string $summary,
        public array $applications,
    ) {}

    /** «art. 147» → «art-147»; minúsculas, sin acentos, lo no alfanumérico pasa a «-». */
    public static function anchor(string $ref): string
    {
        return trim((string) preg_replace('/-+/', '-', Str::slug(str_replace('.', '-', $ref), '-')), '-');
    }

    /** El más grave de sus aplicaciones; sin aplicaciones, «No cubierto aún». */
    public function verdict(): GuidelineVerdict
    {
        $worst = null;

        foreach ($this->applications as $application) {
            if ($worst === null || $application->verdict->severity() > $worst->severity()) {
                $worst = $application->verdict;
            }
        }

        return $worst ?? GuidelineVerdict::NotCovered;
    }

    /**
     * Pendiente en el plan de lineamientos (1.210): alguna aplicación lo deja «No cubierto aún» o «Por revisar», o no
     * tiene ninguna. Una excepción aprobada junto a una aplicación no cubierta sigue pendiente.
     */
    public function isPending(): bool
    {
        if ($this->applications === []) {
            return true;
        }

        foreach ($this->applications as $application) {
            if ($application->verdict === GuidelineVerdict::NotCovered || $application->verdict === GuidelineVerdict::ToReview) {
                return true;
            }
        }

        return false;
    }
}

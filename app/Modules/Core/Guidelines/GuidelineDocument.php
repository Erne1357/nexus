<?php

namespace App\Modules\Core\Guidelines;

final readonly class GuidelineDocument
{
    /**
     * @param  list<string>  $departments  de GuidelineAreas::ALL
     * @param  list<string>  $topics
     * @param  list<GuidelineArticle>  $articles
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $issuer,
        public string $url,
        public bool $official,
        public string $date,
        public ?string $version,
        public GuidelineValidity $validity,
        public string $evidence,
        public string $verifiedOn,
        public ?string $supersededBy,
        public array $departments,
        public array $topics,
        public array $articles,
    ) {}

    /** «Copia no oficial · vigencia por confirmar». */
    public function isUnofficialCopy(): bool
    {
        return ! $this->official;
    }
}

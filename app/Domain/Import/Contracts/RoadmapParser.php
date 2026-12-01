<?php

namespace App\Domain\Import\Contracts;

use App\Domain\Import\Dto\ParsedRoadmap;

interface RoadmapParser
{
    /**
     * Parse raw file contents into the canonical roadmap DTO.
     *
     * @param  array<string, mixed>  $context
     */
    public function parse(string $contents, array $context = []): ParsedRoadmap;
}

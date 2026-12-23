<?php

declare(strict_types=1);

namespace Mindee\V2\Parsing\Inference\Postprocessing;

use Stringable;

/**
 * Represents an error produced during postprocessing execution.
 */
class PostprocessingError implements Stringable
{
    /**
     * @var string A machine-readable code specific to the occurrence of the problem.
     */
    public ?string $code;

    /**
     * @var string A human-readable explanation specific to the occurrence of the problem.
     */
    public ?string $detail;

    /**
     * @var string A short, human-readable summary of the problem.
     */
    public ?string $title;

    /**
     * @param array<string, string|null> $rawResponse Raw server response array.
     */
    public function __construct(array $rawResponse)
    {
        $this->code = $rawResponse['code'];
        $this->detail = $rawResponse['detail'];
        $this->title = $rawResponse['title'];
    }

    public function __toString(): string
    {
        if ($this->code === null || $this->code === '') {
            return $this->detail ?? '';
        }
        return "[$this->code] $this->title: $this->detail";
    }
}

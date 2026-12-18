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
     * @var string|null Postprocessing error code.
     */
    public ?string $code;

    /**
     * @var string|null Postprocessing error message.
     */
    public ?string $message;

    /**
     * @param array<string, string|null> $rawResponse Raw server response array.
     */
    public function __construct(array $rawResponse)
    {
        $this->code = $rawResponse['code'] ?? null;
        $this->message = $rawResponse['message'] ?? null;
    }

    public function __toString(): string
    {
        if ($this->code === null || $this->code === '') {
            return $this->message ?? '';
        }
        return "[$this->code] $this->message";
    }
}

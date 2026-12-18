<?php

declare(strict_types=1);

namespace Mindee\V2\Parsing\Inference\Postprocessing;

use Stringable;

use function floor;
use function is_bool;
use function is_float;
use function is_int;
use function number_format;

/**
 * Holds a single primitive computed value.
 */
class SimpleComputedField extends BaseComputedField implements Stringable
{
    /**
     * @var string|float|boolean|null Field value.
     */
    public $value;

    /**
     * @param array<string, int|float|string|bool|null|array<array-key, mixed>> $rawResponse Raw server response array.
     */
    public function __construct(array $rawResponse)
    {
        parent::__construct($rawResponse);
        $this->value = $rawResponse['value'] ?? null;
        if (is_int($this->value)) {
            $this->value = (float) $this->value;
        }
    }

    public function __toString(): string
    {
        if ($this->value === null) {
            return '';
        }
        if (is_bool($this->value)) {
            return $this->value ? 'True' : 'False';
        }
        if (is_float($this->value)) {
            return $this->value === floor($this->value)
                ? number_format($this->value, 1, '.', '')
                : (string) $this->value;
        }
        return (string) $this->value;
    }
}

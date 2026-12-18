<?php

declare(strict_types=1);

namespace Mindee\V2\Parsing\Inference\Postprocessing;

use ArrayObject;
use InvalidArgumentException;
use Mindee\Parsing\SummaryHelper;
use Stringable;

use function sprintf;

/**
 * Outputs produced by active postprocessings, keyed by name.
 * @extends ArrayObject<string, SimpleComputedField|ObjectComputedField|ListComputedField>
 */
class ComputedFields extends ArrayObject implements Stringable
{
    /**
     * @var array<string, SimpleComputedField|ObjectComputedField|ListComputedField>
     */
    private array $fields = [];

    /**
     * @param array<string, int|float|string|bool|null|array<array-key, mixed>> $rawResponse Raw server response array.
     */
    public function __construct(array $rawResponse)
    {
        foreach ($rawResponse as $key => $value) {
            $this->fields[$key] = BaseComputedField::build($value);
        }
        parent::__construct($this->fields);
    }

    /**
     * @param integer $indent Indent level (each level equals two spaces).
     */
    public function toString(int $indent = 0): string
    {
        if ($this->count() === 0) {
            return '';
        }

        $padding = str_repeat('  ', max(0, $indent));
        $lines = [];

        foreach ($this->fields as $fieldKey => $fieldValue) {
            $line = sprintf('%s:%s:', $padding, $fieldKey);

            if ($fieldValue instanceof ListComputedField) {
                if (!empty($fieldValue->items)) {
                    $line .= $fieldValue->toString($indent);
                }
            } elseif ($fieldValue instanceof ObjectComputedField) {
                $line .= "\n" . $fieldValue->toString($indent);
            } else {
                $value = (string) $fieldValue;
                if ($value !== '') {
                    $line .= ' ' . $value;
                }
            }

            $lines[] = $line;
        }

        return SummaryHelper::cleanOutString(rtrim(implode("\n", $lines), "\r\n"));
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @param string $fieldName Field key to retrieve.
     * @throws InvalidArgumentException When the field does not exist.
     */
    public function get(string $fieldName): SimpleComputedField|ObjectComputedField|ListComputedField
    {
        return $this->fields[$fieldName] ?? throw new InvalidArgumentException("Field $fieldName does not exist.");
    }

    /**
     * @param string $fieldName Field key to retrieve.
     * @throws InvalidArgumentException When the field does not exist or is not a simple field.
     */
    public function getSimpleField(string $fieldName): SimpleComputedField
    {
        $field = $this->get($fieldName);
        if ($field instanceof SimpleComputedField) {
            return $field;
        }
        throw new InvalidArgumentException("Field $fieldName is not a simple field.");
    }

    /**
     * @param string $fieldName Field key to retrieve.
     * @throws InvalidArgumentException When the field does not exist or is not a list field.
     */
    public function getListField(string $fieldName): ListComputedField
    {
        $field = $this->get($fieldName);
        if ($field instanceof ListComputedField) {
            return $field;
        }
        throw new InvalidArgumentException("Field $fieldName is not a list field.");
    }

    /**
     * @param string $fieldName Field key to retrieve.
     * @throws InvalidArgumentException When the field does not exist or is not an object field.
     */
    public function getObjectField(string $fieldName): ObjectComputedField
    {
        $field = $this->get($fieldName);
        if ($field instanceof ObjectComputedField) {
            return $field;
        }
        throw new InvalidArgumentException("Field $fieldName is not an object field.");
    }
}

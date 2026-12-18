<?php

declare(strict_types=1);

namespace Mindee\V2\Parsing\Inference\Postprocessing;

use InvalidArgumentException;
use Stringable;

/**
 * Holds a dictionary of sub-fields.
 */
class ObjectComputedField extends BaseComputedField implements Stringable
{
    /**
     * @var ComputedFields Sub-fields keyed by their name.
     */
    public ComputedFields $fields;

    /**
     * @param array<string, int|float|string|bool|null|array<array-key, mixed>> $rawResponse Raw server response array.
     */
    public function __construct(array $rawResponse)
    {
        parent::__construct($rawResponse);
        $this->fields = new ComputedFields($rawResponse['fields'] ?? []);
    }

    /**
     * @param integer $indent Indent level of the parent context (each level equals two spaces).
     */
    public function toString(int $indent = 0): string
    {
        return $this->fields->toString($indent + 1);
    }

    /**
     * Same as toString(), without the leading padding of the first line.
     *
     * @param integer $indent Indent level of the parent context (each level equals two spaces).
     */
    public function toStringFromList(int $indent = 0): string
    {
        return ltrim($this->fields->toString($indent + 1));
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @param string $fieldKey Key of the sub-field to retrieve.
     * @throws InvalidArgumentException When the field does not exist or is not a simple field.
     */
    public function getSimpleField(string $fieldKey): SimpleComputedField
    {
        return $this->fields->getSimpleField($fieldKey);
    }

    /**
     * @param string $fieldKey Key of the sub-field to retrieve.
     * @throws InvalidArgumentException When the field does not exist or is not a list field.
     */
    public function getListField(string $fieldKey): ListComputedField
    {
        return $this->fields->getListField($fieldKey);
    }

    /**
     * @param string $fieldKey Key of the sub-field to retrieve.
     * @throws InvalidArgumentException When the field does not exist or is not an object field.
     */
    public function getObjectField(string $fieldKey): self
    {
        return $this->fields->getObjectField($fieldKey);
    }

    /**
     * @return array<string, ObjectComputedField> Object sub-fields keyed by name.
     */
    public function getObjectFields(): array
    {
        $out = [];
        foreach ($this->fields as $fieldName => $field) {
            if ($field instanceof self) {
                $out[$fieldName] = $field;
            }
        }
        return $out;
    }
}

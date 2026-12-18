<?php

declare(strict_types=1);

namespace Mindee\V2\Parsing\Inference\Postprocessing;

use Stringable;

use function array_filter;
use function array_values;

/**
 * Holds a list of computed items.
 */
class ListComputedField extends BaseComputedField implements Stringable
{
    /**
     * @var array<SimpleComputedField|ObjectComputedField|ListComputedField> List of computed items.
     */
    public array $items;

    /**
     * @param array<string, int|float|string|bool|null|array<array-key, mixed>> $rawResponse Raw server response array.
     */
    public function __construct(array $rawResponse)
    {
        parent::__construct($rawResponse);
        $this->items = [];
        foreach ($rawResponse['items'] ?? [] as $item) {
            $this->items[] = BaseComputedField::build($item);
        }
    }

    /**
     * @param integer $indent Indent level of the parent context (each level equals two spaces).
     */
    public function toString(int $indent = 0): string
    {
        if (empty($this->items)) {
            return "\n";
        }

        $separator = "\n" . str_repeat('  ', max(0, $indent + 1)) . '* ';
        $out = '';

        foreach ($this->items as $item) {
            $out .= $separator;
            if ($item instanceof ObjectComputedField) {
                $out .= $item->toStringFromList($indent + 1);
            } elseif ($item instanceof self) {
                $out .= $item->toString($indent + 1);
            } else {
                $out .= (string) $item;
            }
        }

        return $out;
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @return array<SimpleComputedField> List of simple field items.
     */
    public function getSimpleItems(): array
    {
        return array_values(array_filter($this->items, static fn($item) => $item instanceof SimpleComputedField));
    }

    /**
     * @return array<ObjectComputedField> List of object field items.
     */
    public function getObjectItems(): array
    {
        return array_values(array_filter($this->items, static fn($item) => $item instanceof ObjectComputedField));
    }

    /**
     * @return array<ListComputedField> List of list field items.
     */
    public function getListItems(): array
    {
        return array_values(array_filter($this->items, static fn($item) => $item instanceof self));
    }
}

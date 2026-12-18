<?php

declare(strict_types=1);

namespace Mindee\V2\Parsing\Inference\Postprocessing;

use function array_is_list;
use function array_key_exists;
use function is_array;

/**
 * Base class for all computed fields.
 */
abstract class BaseComputedField
{
    /**
     * @var PostprocessingError|null Error produced during postprocessing, if any.
     */
    public ?PostprocessingError $error;

    /**
     * @param array<string, int|float|string|bool|null|array<array-key, mixed>> $rawResponse Raw server response array.
     */
    public function __construct(array $rawResponse)
    {
        $this->error = isset($rawResponse['error'])
            ? new PostprocessingError($rawResponse['error'])
            : null;
    }

    /**
     * @return boolean Whether this computed field has an error.
     */
    public function hasError(): bool
    {
        return $this->error !== null;
    }

    /**
     * @param mixed $raw Raw value of a computed field, wrapped or unwrapped.
     */
    public static function build(mixed $raw): SimpleComputedField|ListComputedField|ObjectComputedField
    {
        if (!is_array($raw)) {
            return new SimpleComputedField(['value' => $raw]);
        }
        if (array_is_list($raw)) {
            return new ListComputedField(['items' => $raw]);
        }
        if (array_key_exists('items', $raw) && ($raw['items'] === null || is_array($raw['items']))) {
            return new ListComputedField($raw);
        }
        if (array_key_exists('fields', $raw)) {
            return new ObjectComputedField($raw);
        }
        if (array_key_exists('value', $raw)) {
            return new SimpleComputedField($raw);
        }

        $error = $raw['error'] ?? null;
        if ($error !== null) {
            unset($raw['error']);
        }
        return new ObjectComputedField(['fields' => $raw, 'error' => $error]);
    }
}

<?php

declare(strict_types=1);

namespace V2\Product\Extraction;

use Mindee\Geometry\Point;
use Mindee\Input\LocalResponse;
use Mindee\V2\Parsing\Inference\Field\FieldConfidence;
use Mindee\V2\Parsing\Inference\Field\ListField;
use Mindee\V2\Parsing\Inference\Field\ObjectField;
use Mindee\V2\Parsing\Inference\Field\SimpleField;
use Mindee\V2\Product\Extraction\ExtractionResponse;
use PHPUnit\Framework\TestCase;
use TestingUtilities;

/**
 * MindeeV2 - Extraction Response
 */
class ExtractionResponseTest extends TestCase
{
    private function loadResponse(string $filePath): ExtractionResponse
    {
        $fullPath = TestingUtilities::getV2ProductDir() . "/extraction/$filePath";
        self::assertFileExists($fullPath, "Resource file must exist: $filePath");

        $localResponse = new LocalResponse($fullPath);
        return $localResponse->deserializeResponse(ExtractionResponse::class);
    }

    private function readFileAsString(string $path): string
    {
        self::assertFileExists($path, "Resource file must exist: $path");

        return file_get_contents($path);
    }

    private function testSimpleFieldString(SimpleField $field): void
    {
        self::assertNotNull($field);
        self::assertSame($field->value, $field->getStringValue());
        self::assertIsArray($field->locations);
    }

    private function testObjectSubFieldSimpleString(string $fieldName, SimpleField $subField): void
    {
        self::assertStringStartsWith('subfield_', $fieldName);
        $this->testSimpleFieldString($subField);
    }

    /**
     * all properties are valid
     */
    public function testFinancialDocumentWhenEmptyHasValidProperties(): void
    {
        $response = $this->loadResponse('financial_document/blank.json');
        $fields = $response->inference->result->fields;

        self::assertCount(21, $fields, 'Expected 21 fields');

        self::assertInstanceOf(
            SimpleField::class,
            $fields['total_amount'],
            "Field 'total_amount' must be a SimpleField"
        );
        $totalAmount = $fields->getSimpleField('total_amount');
        self::assertEmpty($totalAmount->value);
        self::assertNull($totalAmount->getFloatValue());

        self::assertInstanceOf(
            ListField::class,
            $fields['taxes'],
            "Field 'taxes' must be a ListField"
        );
        $taxes = $fields->getListField('taxes');
        self::assertEmpty($taxes->items);

        self::assertInstanceOf(
            ObjectField::class,
            $fields['supplier_address'],
            "Field 'supplier_address' must be an ObjectField"
        );
        $supplierAddress = $fields->getObjectField('supplier_address');
        self::assertCount(9, $supplierAddress->fields);

        foreach ($fields as $fieldName => $field) {
            if (null === $field) {
                continue;
            }
            if ($field instanceof ListField) {
                self::assertEmpty($field->items, "Field $fieldName.items must be empty");
            } elseif ($field instanceof ObjectField) {
                foreach ($field->fields as $subFieldName => $subField) {
                    self::assertEmpty($subField->value, "Field $fieldName.$subFieldName must be empty");
                }
            } elseif ($field instanceof SimpleField) {
                self::assertIsNotObject($field->value, "Field $fieldName must be a scalar value");
            } else {
                self::fail("Unknown field type: $fieldName");
            }
        }
    }

    /**
     * every exposed property is valid and consistent
     */
    public function testFinancialDocumentWhenCompleteHasValidProperties(): void
    {
        $response = $this->loadResponse('financial_document/complete.json');
        $inference = $response->inference;

        self::assertNotNull($inference, 'Inference must not be null');
        self::assertSame('12345678-1234-1234-1234-123456789abc', $inference->id, 'ExtractionInference ID mismatch');

        $job = $inference->job;
        self::assertSame('12345678-1234-1234-1234-jobid1234567', $job->id, 'Job ID mismatch');

        $model = $inference->model;
        self::assertNotNull($model, 'Model must not be null');
        self::assertSame('12345678-1234-1234-1234-123456789abc', $model->id, 'Model ID mismatch');

        $file = $inference->file;
        self::assertNotNull($file, 'File must not be null');
        self::assertSame('complete.jpg', $file->name, 'File name mismatch');
        self::assertSame(1, $file->pageCount, 'File page count mismatch');
        self::assertSame('image/jpeg', $file->mimeType, 'File MIME type mismatch');
        self::assertNull($file->alias ?? null, 'File alias must be null for this payload');

        $fields = $inference->result->fields;
        self::assertCount(21, $fields, 'Expected 21 fields in the payload');

        $date = $fields->getSimpleField('date');
        self::assertSame('2019-11-02', $date->getStringValue(), "'date' value mismatch");

        $taxes = $fields->getListField('taxes');
        self::assertNotNull($taxes, "'taxes' field must exist");
        self::assertCount(1, $taxes->getObjectItems(), "'taxes' list must contain exactly one item");

        $taxItemObj = $taxes->getObjectItems()[0];
        self::assertCount(3, $taxItemObj->fields, 'Tax ObjectField must contain 3 sub-fields');

        $baseTax = $taxItemObj->getSimpleField('base');
        self::assertSame(31.5, $baseTax->getFloatValue(), "'taxes.base' value mismatch");
        self::assertNotNull((string) $taxes, "'taxes'.__toString() must not be null");

        $supplierAddress = $fields->getObjectField('supplier_address');
        self::assertNotNull($supplierAddress, "'supplier_address' field must exist");

        $country = $supplierAddress->getSimpleField('country');
        self::assertSame('USA', $country->getStringValue(), 'Country mismatch');
        self::assertSame('USA', (string) $country, "'country'.__toString() mismatch");
        self::assertNotNull((string) $supplierAddress, "'supplier_address'.__toString() must not be null");

        $customerAddr = $fields->getObjectField('customer_address');
        $city = $customerAddr->getSimpleField('city');
        self::assertSame('New York', $city->getStringValue(), 'City mismatch');

        self::assertNull($inference->result->options ?? null, 'Options must be null');

        $activeOptions = $inference->activeOptions;
        self::assertNotNull($activeOptions);
        self::assertFalse($activeOptions->confidence);
        self::assertFalse($activeOptions->rag);
        self::assertFalse($activeOptions->rawText);
        self::assertFalse($activeOptions->textContext);
        self::assertFalse($activeOptions->polygon);
    }

    /**
     * exposes polygon coordinates and confidence comparisons
     */
    public function testFinancialDocumentWithCoordinatesExposesPolygonAndConfidenceComparisons(): void
    {
        $response = $this->loadResponse('financial_document/complete_with_coordinates.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $fields = $response->inference->result->fields;

        $dateField = $fields->getSimpleField('date');
        self::assertCount(1, $dateField->locations);

        $location = $dateField->locations[0];
        self::assertNotNull($location);
        self::assertSame(0, $location->page);
        self::assertSame(
            0.948979073166918,
            $location->polygon->coordinates[0]->getX()
        );
        self::assertSame(
            0.23097924535067715,
            $location->polygon->coordinates[0]->getY()
        );
        self::assertSame(0.85422, $location->polygon->coordinates[1][0]);
        self::assertSame(0.230072, $location->polygon->coordinates[1][1]);
        self::assertSame(
            0.8540899268330819,
            $location->polygon->coordinates[2][0]
        );
        self::assertSame(
            0.24365775464932288,
            $location->polygon->coordinates[2][1]
        );
        self::assertSame(0.948849, $location->polygon->coordinates[3][0]);
        self::assertSame(0.244565, $location->polygon->coordinates[3][1]);
        self::assertEquals(
            new Point(0.9015345, 0.23731850000000002),
            $location->polygon->getCentroid()
        );
        self::assertSame(FieldConfidence::Medium, $dateField->confidence);
        self::assertSame(FieldConfidence::Medium->rank(), $dateField->confidence->rank());
        self::assertTrue(FieldConfidence::Medium->equal($dateField->confidence));
        self::assertLessThan(FieldConfidence::High->rank(), $dateField->confidence->rank());
        self::assertGreaterThan(FieldConfidence::Low->rank(), $dateField->confidence->rank());
        self::assertTrue($dateField->confidence->greaterThan(FieldConfidence::Low));
        self::assertTrue($dateField->confidence->greaterThanOrEqual(FieldConfidence::Low));
        self::assertTrue($dateField->confidence->greaterThanOrEqual(FieldConfidence::Medium));
        self::assertTrue($dateField->confidence->lessThanOrEqual(FieldConfidence::Medium));
        self::assertTrue($dateField->confidence->lessThanOrEqual(FieldConfidence::Certain));
        self::assertTrue($dateField->confidence->lessThan(FieldConfidence::Certain));
        self::assertSame('Medium', $dateField->confidence->value);

        $activeOptions = $inference->activeOptions;
        self::assertTrue($activeOptions->polygon);
        self::assertFalse($activeOptions->confidence);
        self::assertFalse($activeOptions->rag);
        self::assertFalse($activeOptions->rawText);
        self::assertFalse($activeOptions->textContext);
    }

    /**
     * all nested structures are typed correctly
     */
    public function testDeepNestedFieldsAreTypedCorrectly(): void
    {
        $response = $this->loadResponse('deep_nested_fields.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $root = $inference->result->fields;
        self::assertInstanceOf(SimpleField::class, $root->get('field_simple'));
        self::assertInstanceOf(ObjectField::class, $root->get('field_object'));

        $fieldObject = $root->get('field_object');
        self::assertInstanceOf(ObjectField::class, $fieldObject);
        self::assertInstanceOf(SimpleField::class, $fieldObject->getSimpleField('sub_object_simple'));
        self::assertInstanceOf(ListField::class, $fieldObject->getListField('sub_object_list'));
        self::assertInstanceOf(ObjectField::class, $fieldObject->getObjectField('sub_object_object'));
        self::assertCount(1, $fieldObject->getSimpleFields());
        self::assertCount(1, $fieldObject->getListFields());
        self::assertCount(1, $fieldObject->getObjectFields());
        $lvl1 = $fieldObject->fields;
        self::assertInstanceOf(SimpleField::class, $lvl1->get('sub_object_simple'));
        self::assertInstanceOf(ListField::class, $lvl1->get('sub_object_list'));
        self::assertInstanceOf(ObjectField::class, $lvl1->get('sub_object_object'));
        self::assertCount(1, $lvl1->get('sub_object_object')->getListFields());
        self::assertCount(1, $lvl1->get('sub_object_object')->getObjectFields());
        self::assertCount(1, $lvl1->get('sub_object_object')->getListField('sub_object_object_sub_object_list')->items);
        self::assertSame(
            'value_6',
            $lvl1->get('sub_object_object')->getSimpleField('sub_object_object_sub_object_simple')->getStringValue()
        );

        $subObjectObject = $lvl1->get('sub_object_object');
        self::assertInstanceOf(ObjectField::class, $subObjectObject);
        $lvl2 = $subObjectObject->fields;
        self::assertInstanceOf(ListField::class, $lvl2->get('sub_object_object_sub_object_list'));

        $nestedList = $lvl2->get('sub_object_object_sub_object_list');
        self::assertInstanceOf(ListField::class, $nestedList);
        $items = $nestedList->items;
        self::assertNotEmpty($items);
        self::assertInstanceOf(ObjectField::class, $items[0]);

        $firstItem = $items[0];
        self::assertInstanceOf(ObjectField::class, $firstItem);
        $deepSimple = $firstItem->fields->get('sub_object_object_sub_object_list_simple');
        self::assertInstanceOf(SimpleField::class, $deepSimple);
        self::assertSame('value_9', $deepSimple->getStringValue());
    }

    /**
     * file properties are exposed
     */
    public function testStandardFieldTypesExposesFileProperties(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $file = $inference->file;
        self::assertNotNull($file);
        self::assertSame('test-file-name.jpg', $file->name);
        self::assertSame('image/jpeg', $file->mimeType);
        self::assertSame(1, $file->pageCount);
        self::assertNull($file->alias);
    }

    /**
     * simple fields are recognised
     */
    public function testStandardFieldTypesRecognisesSimpleFields(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $fields = $inference->result->fields;

        self::assertInstanceOf(SimpleField::class, $fields->get('field_simple_string'));

        $fieldSimpleString = $fields->getSimpleField('field_simple_string');
        $this->testSimpleFieldString($fieldSimpleString);
        self::assertIsString($fieldSimpleString->getStringValue());
        self::assertSame(FieldConfidence::Certain, $fieldSimpleString->confidence);
        self::assertCount(1, $fieldSimpleString->locations);

        $fieldSimpleFloat = $fields->get('field_simple_float');
        self::assertInstanceOf(SimpleField::class, $fieldSimpleFloat);
        self::assertIsFloat($fieldSimpleFloat->value);
        self::assertSame($fieldSimpleFloat->value, $fieldSimpleFloat->getFloatValue());
        self::assertSame(1.1, $fieldSimpleFloat->getFloatValue());
        self::assertSame(FieldConfidence::High, $fieldSimpleFloat->confidence);

        $fieldSimpleInt = $fields->get('field_simple_int');
        self::assertInstanceOf(SimpleField::class, $fieldSimpleInt);
        self::assertIsFloat($fieldSimpleInt->value);
        self::assertSame($fieldSimpleInt->value, $fieldSimpleInt->getFloatValue());
        self::assertSame(12.0, $fieldSimpleInt->getFloatValue());
        self::assertSame(FieldConfidence::Medium, $fieldSimpleInt->confidence);

        $fieldSimpleZero = $fields->get('field_simple_zero');
        self::assertInstanceOf(SimpleField::class, $fieldSimpleZero);
        self::assertSame(FieldConfidence::Low, $fieldSimpleZero->confidence);
        self::assertIsFloat($fieldSimpleZero->value);
        self::assertSame(0.0, $fieldSimpleZero->getFloatValue());

        $fieldSimpleBool = $fields->get('field_simple_bool');
        self::assertInstanceOf(SimpleField::class, $fieldSimpleBool);
        self::assertIsBool($fieldSimpleBool->value);
        self::assertSame($fieldSimpleBool->value, $fieldSimpleBool->getBoolValue());

        $fieldSimpleNull = $fields->get('field_simple_null');
        self::assertInstanceOf(SimpleField::class, $fieldSimpleNull);
        self::assertNull($fieldSimpleNull->value);
        self::assertNull($fieldSimpleNull->getStringValue());
        self::assertNull($fieldSimpleNull->getFloatValue());
        self::assertNull($fieldSimpleNull->getBoolValue());
    }

    /**
     * simple list fields are recognised
     */
    public function testStandardFieldTypesRecognisesSimpleListFields(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $fields = $inference->result->fields;

        $listField = $fields->get('field_simple_list');
        self::assertInstanceOf(ListField::class, $listField);

        // Low level (dynamic) access
        $dynamicItems = $listField->items;
        self::assertCount(2, $dynamicItems);
        $firstDynamicItem = $dynamicItems[0];
        self::assertInstanceOf(SimpleField::class, $firstDynamicItem);
        self::assertSame(FieldConfidence::Medium, $firstDynamicItem->confidence);
        self::assertIsString($firstDynamicItem->value);
        foreach ($dynamicItems as $item) {
            self::assertInstanceOf(SimpleField::class, $item);
            $this->testSimpleFieldString($item);
            self::assertCount(1, $item->locations);
        }

        // High level (typed) access
        $simpleItems = $listField->getSimpleItems();
        self::assertCount(2, $simpleItems);
        $firstSimpleItem = $simpleItems[0];
        self::assertSame(FieldConfidence::Medium, $firstSimpleItem->confidence);
        foreach ($simpleItems as $itemField) {
            $this->testSimpleFieldString($itemField);
            self::assertCount(1, $itemField->locations);
        }

        self::assertEmpty($listField->getObjectItems());
    }

    /**
     * object field variants are recognised
     */
    public function testStandardFieldTypesRecognisesObjectFields(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $fields = $inference->result->fields;

        $fieldObject = $fields->get('field_object');
        self::assertInstanceOf(ObjectField::class, $fieldObject);

        $subFieldsDynamic = $fieldObject->fields;
        self::assertCount(2, $subFieldsDynamic);
        $dynamicSubfield1 = $subFieldsDynamic->getSimpleField('subfield_1');
        self::assertIsString($dynamicSubfield1->value);
        self::assertSame(FieldConfidence::High, $dynamicSubfield1->confidence);
        foreach ($subFieldsDynamic as $fieldName => $subField) {
            self::assertInstanceOf(SimpleField::class, $subField);
            $this->testObjectSubFieldSimpleString($fieldName, $subField);
        }

        $subFieldsSimple = $fieldObject->getSimpleFields();
        self::assertCount(2, $subFieldsSimple);
        $simpleSubfield1 = $subFieldsSimple[0];
        self::assertSame(FieldConfidence::High, $simpleSubfield1->confidence);
        foreach ($subFieldsSimple as $subField) {
            $this->testSimpleFieldString($subField);
        }
    }

    /**
     * object list fields are recognised
     */
    public function testStandardFieldTypesRecognisesObjectListFields(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $fields = $inference->result->fields;

        $listField = $fields->get('field_object_list');
        self::assertInstanceOf(ListField::class, $listField);

        $dynamicItems = $listField->items;
        self::assertCount(2, $dynamicItems);
        $firstDynamicItem = $dynamicItems[0];
        self::assertInstanceOf(ObjectField::class, $firstDynamicItem);
        self::assertSame(
            FieldConfidence::Low,
            $firstDynamicItem->fields->getSimpleField('subfield_1')->confidence
        );
        foreach ($dynamicItems as $item) {
            self::assertInstanceOf(ObjectField::class, $item);
            self::assertCount(2, $item->fields);
        }

        $objectItems = $listField->getObjectItems();
        self::assertCount(2, $objectItems);
        $firstObjectItem = $objectItems[0];
        self::assertSame(
            FieldConfidence::Low,
            $firstObjectItem->getSimpleField('subfield_1')->confidence
        );
        foreach ($objectItems as $itemField) {
            self::assertNotNull($itemField);
            self::assertCount(2, $itemField->getSimpleFields());
            $itemSubfield1 = $itemField->fields->getSimpleField('subfield_1');
            self::assertIsString($itemSubfield1->value);
            foreach ($itemField->fields as $fieldName => $subfield) {
                self::assertInstanceOf(SimpleField::class, $subfield);
                $this->testObjectSubFieldSimpleString($fieldName, $subfield);
            }
        }

        self::assertEmpty($listField->getSimpleItems());
    }

    /**
     * allow getting fields using generics
     */
    public function testStandardFieldTypesAllowsGettingFieldsUsingGenerics(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $inference = $response->inference;
        self::assertNotNull($inference);
        $fields = $inference->result->fields;

        self::assertSame(
            $fields->get('field_simple_bool'),
            $fields->getSimpleField('field_simple_bool')
        );
        self::assertSame(
            $fields->get('field_simple_list'),
            $fields->getListField('field_simple_list')
        );
        self::assertSame(
            $fields->get('field_object'),
            $fields->getObjectField('field_object')
        );
    }

    /**
     * confidence and locations are usable
     */
    public function testStandardFieldTypesExposesUsableConfidenceAndLocations(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $fields = $inference->result->fields;

        $fieldSimpleString = $fields->getSimpleField('field_simple_string');
        $confidence = $fieldSimpleString->confidence;
        $isCertain = $confidence === FieldConfidence::Certain;
        self::assertTrue($isCertain);
        self::assertSame(4, $confidence->rank());
        self::assertTrue($confidence->greaterThanOrEqual(FieldConfidence::Certain));
        self::assertTrue($confidence->greaterThan(FieldConfidence::Medium));
        self::assertTrue($confidence->lessThanOrEqual(FieldConfidence::Certain));
        self::assertFalse($confidence->lessThan(FieldConfidence::Certain));

        $locations = $fieldSimpleString->locations;
        self::assertCount(1, $locations);
        $location = $locations[0];

        $polygon = $location->polygon;
        $coords = $polygon->coordinates;
        self::assertCount(4, $coords);
        $topX = $coords[0]->getX();
        self::assertSame(0.0, $topX);

        $center = $polygon->getCentroid();
        self::assertEqualsWithDelta(0.5, $center->getX(), 0.00001);

        $pageIndex = $location->page;
        self::assertSame(0, $pageIndex);
    }

    /**
     * RST output is valid
     */
    public function testRstOutputIsValid(): void
    {
        $response = $this->loadResponse('standard_field_types.json');
        $expectedRst = $this->readFileAsString(
            TestingUtilities::getV2ProductDir() . '/extraction/standard_field_types.rst'
        );
        $inference = $response->inference;
        self::assertNotNull($inference);
        self::assertSame($expectedRst, (string) ($response->inference));
    }

    /**
     * raw texts option is parsed and exposed
     */
    public function testRawTextWhenActivatedIsParsedAndExposed(): void
    {
        $response = $this->loadResponse('raw_texts.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $activeOptions = $inference->activeOptions;
        self::assertTrue($activeOptions->rawText);
        self::assertFalse($activeOptions->polygon);
        self::assertFalse($activeOptions->confidence);
        self::assertFalse($activeOptions->rag);
        self::assertFalse($activeOptions->textContext);
        self::assertFalse($activeOptions->dataSchema->replace);

        self::assertNull($inference->result->rag);

        $rawText = $inference->result->rawText;
        self::assertNotNull($rawText);
        self::assertCount(2, $rawText->pages);

        $first = $rawText->pages[0];
        self::assertSame('This is the raw text of the first page...', $first->content);

        foreach ($rawText->pages as $page) {
            self::assertIsString($page->content);
            self::assertNotEmpty($page->content);
        }
    }

    /**
     * RAG metadata is exposed when matched
     */
    public function testRagWhenMatchedExposesMetadata(): void
    {
        $response = $this->loadResponse('rag_matched.json');
        $inference = $response->inference;
        self::assertNotNull($inference);
        self::assertSame('12345abc-1234-1234-1234-123456789abc', $inference->result->rag->retrievedDocumentId);
    }

    /**
     * RAG metadata is exposed when not matched
     */
    public function testRagWhenNotMatchedExposesMetadata(): void
    {
        $response = $this->loadResponse('rag_not_matched.json');
        $inference = $response->inference;
        self::assertNotNull($inference);
        self::assertNull($inference->result->rag->retrievedDocumentId);
    }

    /**
     * text context is present and true when enabled
     */
    public function testTextContextWhenEnabledIsPresentAndTrue(): void
    {
        $response = $this->loadResponse('text_context_enabled.json');
        $inference = $response->inference;
        self::assertNotNull($inference);
        $activeOptions = $inference->activeOptions;
        self::assertFalse($activeOptions->polygon);
        self::assertFalse($activeOptions->confidence);
        self::assertFalse($activeOptions->rag);
        self::assertFalse($activeOptions->rawText);
        self::assertTrue($activeOptions->textContext);
    }

    /**
     * data schema is present and true when enabled
     */
    public function testDataSchemaWhenEnabledIsPresentAndTrue(): void
    {
        $response = $this->loadResponse('data_schema_replace.json');
        $inference = $response->inference;
        self::assertNotNull($inference);
        $fields = $inference->result->fields;
        self::assertSame('a test value', $fields->getSimpleField('test_replace')->getStringValue());

        self::assertTrue($inference->activeOptions->dataSchema->replace);
    }

    /**
     * computed fields deserialize successfully when all are filled
     */
    public function testPostprocessingWhenAllFilledDeserializesComputedFields(): void
    {
        $response = $this->loadResponse('postprocessing/response_all_filled.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $computedFields = $inference->result->computedFields;
        self::assertNotNull($computedFields);
        self::assertCount(5, $computedFields);

        self::assertTrue($computedFields->getSimpleField('is_adult')->value);
        self::assertSame(
            '123 ANY STREET, TORONTO, ON, MOM OMO, Canada',
            $computedFields->getSimpleField('complete_address')->value
        );
        self::assertEquals(-924.0, $computedFields->getSimpleField('days_valid')->value);
        self::assertCount(2, $computedFields->getListField('given_names_list')->items);

        $holder = $computedFields->getObjectField('holder');
        self::assertCount(2, $holder->getListField('given_names')->getSimpleItems());
        self::assertSame('JANE', $holder->getListField('given_names')->getSimpleItems()[0]->value);
        self::assertSame('DOE', $holder->getSimpleField('surnames')->value);
        self::assertSame('1975-11-20', $holder->getSimpleField('date_of_birth')->value);
        self::assertEquals(51.0, $holder->getSimpleField('age')->value);
        self::assertSame('TORONTO', $holder->getObjectField('details')->getSimpleField('city')->value);

        $expectedRst = $this->readFileAsString(
            TestingUtilities::getV2ProductDir() . '/extraction/postprocessing/response_all_filled.rst'
        );
        self::assertSame($expectedRst, (string) $inference);
    }

    /**
     * computed field error details are exposed
     */
    public function testPostprocessingWhenOneErrorExposesErrorDetails(): void
    {
        $response = $this->loadResponse('postprocessing/response_errors.json');
        $inference = $response->inference;
        self::assertNotNull($inference);

        $computedFields = $inference->result->computedFields;
        self::assertNotNull($computedFields);
        self::assertCount(5, $computedFields);

        $errorField = $computedFields->getSimpleField('complete_address');
        self::assertNull($errorField->value);
        self::assertNotNull($errorField->error);
        self::assertTrue($errorField->hasError());
        self::assertSame('POSTPROC-001', $errorField->error->code);
        self::assertSame('Postprocessing Input Error', $errorField->error->title);
        self::assertStringContainsString('no populated components', $errorField->error->detail);

        $holderField = $computedFields->getObjectField('holder');
        self::assertCount(0, $holderField->fields);
        self::assertNotNull($holderField->error);
        self::assertTrue($holderField->hasError());
        self::assertSame('POSTPROC-002', $holderField->error->code);
        self::assertSame('Postprocessing Execution Error', $holderField->error->title);
        self::assertStringContainsString('compute object', $holderField->error->detail);
    }
}

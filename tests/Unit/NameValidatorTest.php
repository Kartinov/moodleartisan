<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Support\NameValidator;
use PHPUnit\Framework\TestCase;

final class NameValidatorTest extends TestCase
{
    private NameValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new NameValidator();
    }

    public function testValidStandardNames(): void
    {
        self::assertTrue($this->validator->validate('local', 'inventory')->valid);
        self::assertTrue($this->validator->validate('local', 'inventory_v2')->valid);
        self::assertTrue($this->validator->validate('block', 'my_widget')->valid);
        self::assertTrue($this->validator->validate('theme', 'campus_dark')->valid);
        self::assertTrue($this->validator->validate('tool', 'bulk_sync')->valid);
        self::assertTrue($this->validator->validate('report', 'course_health')->valid);
    }

    public function testInvalidStandardNames(): void
    {
        self::assertFalse($this->validator->validate('local', '')->valid);
        self::assertFalse($this->validator->validate('local', 'a')->valid);
        self::assertFalse($this->validator->validate('local', 'Inventory')->valid);
        self::assertFalse($this->validator->validate('local', 'my-plugin')->valid);
        self::assertFalse($this->validator->validate('local', 'my__plugin')->valid);
        self::assertFalse($this->validator->validate('local', '2fast')->valid);
        self::assertFalse($this->validator->validate('local', 'trailing_')->valid);
    }

    public function testModForbidsUnderscoresAndCoreSubsystems(): void
    {
        self::assertTrue($this->validator->validate('mod', 'flashcards', ['course', 'user'])->valid);
        self::assertTrue($this->validator->validate('mod', 'quiz2', ['course', 'user'])->valid);
        self::assertFalse($this->validator->validate('mod', 'flash_cards', ['course', 'user'])->valid);
        self::assertFalse($this->validator->validate('mod', 'course', ['course', 'user'])->valid);
    }

    public function testQtypeForbidsRandom(): void
    {
        self::assertFalse($this->validator->validate('qtype', 'random')->valid);
        self::assertTrue($this->validator->validate('qtype', 'formula')->valid);
    }

    public function testValidateIdentifier(): void
    {
        self::assertTrue($this->validator->validateIdentifier('order')->valid);
        self::assertTrue($this->validator->validateIdentifier('order_summary_2')->valid);
        self::assertFalse($this->validator->validateIdentifier('Order')->valid);
        self::assertFalse($this->validator->validateIdentifier('order-item')->valid);
        self::assertFalse($this->validator->validateIdentifier('order__item')->valid);
    }

    public function testToTitle(): void
    {
        self::assertSame('Inventory Manager', NameValidator::toTitle('inventory_manager'));
        self::assertSame('Flashcards', NameValidator::toTitle('flashcards'));
    }
}

<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Form\Type;

use HeimrichHannot\FlareBundle\Form\Type\DateRangeFilterType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

final class DateRangeFilterTypeTest extends TestCase
{
    public function testIncludesEntireLastDayAcrossClockChanges(): void
    {
        $timezone = \date_default_timezone_get();
        \date_default_timezone_set('Europe/Berlin');

        try
        {
            foreach (['2026-03-29' => '+02:00', '2026-10-25' => '+01:00'] as $day => $offset)
            {
                $form = $this->submit($day, $day);
                self::assertTrue($form->isValid());
                self::assertSame($day . ' 00:00:00', $form->get('from')->getData()->format('Y-m-d H:i:s'));
                self::assertSame($day . ' 23:59:59' . $offset, $form->get('to')->getData()->format('Y-m-d H:i:sP'));
                self::assertSame($day, $form->get('to')->getViewData());
            }
        }
        finally
        {
            \date_default_timezone_set($timezone);
        }
    }

    public function testOpenAndInvalidRanges(): void
    {
        self::assertNull($this->submit('2026-12-19', '')->get('to')->getData());
        self::assertFalse($this->submit('2026-12-20', '2026-12-19')->isValid());
        self::assertFalse($this->submit('', 'invalid')->isValid());
    }

    private function submit(string $from, string $to): FormInterface
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();

        return $factory->create(DateRangeFilterType::class, null, ['required' => false])
            ->submit(['from' => $from, 'to' => $to]);
    }
}

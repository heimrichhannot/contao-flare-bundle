<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Form\Type;

use HeimrichHannot\FlareBundle\Form\Type\DateRangeFilterType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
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
                static::assertTrue($form->isValid());
                static::assertSame($day . ' 00:00:00', $form->get('from')->getData()->format('Y-m-d H:i:s'));
                static::assertSame($day . ' 23:59:59' . $offset, $form->get('to')->getData()->format('Y-m-d H:i:sP'));
                static::assertSame($day, $form->get('to')->getViewData());
            }
        }
        finally
        {
            \date_default_timezone_set($timezone);
        }
    }

    public function testClockChangesInTheFinalHour(): void
    {
        $timezone = \date_default_timezone_get();

        try
        {
            \date_default_timezone_set('America/Santiago');
            $to = $this->submit('', '2026-04-04')->get('to');
            static::assertSame('2026-04-04', $to->getViewData());
            static::assertSame('2026-04-04 23:59:59-04:00', $to->getData()->format('Y-m-d H:i:sP'));

            \date_default_timezone_set('America/Nuuk');
            $to = $this->submit('', '2026-03-28')->get('to');
            static::assertSame('2026-03-28', $to->getViewData());
            // The final hour is skipped under current Nuuk rules, but exists in older timezone databases.
            $nextDay = new \DateTimeImmutable('2026-03-29 00:00:00');
            static::assertSame($nextDay->getTimestamp() - 1, $to->getData()->getTimestamp());
        }
        finally
        {
            \date_default_timezone_set($timezone);
        }
    }

    public function testImmutableUpperBoundIncludesTheEntireDay(): void
    {
        $builder = $this->createRangeBuilder();

        $builder->get('to')->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event): void {
            $event->setData(\DateTimeImmutable::createFromInterface($event->getData()));
        }, 10);

        $form = $builder->getForm()->submit(['from' => '', 'to' => '2026-12-19']);
        static::assertTrue($form->isValid());
        static::assertSame('2026-12-19 23:59:59', $form->get('to')->getData()->format('Y-m-d H:i:s'));
        static::assertSame('2026-12-19', $form->get('to')->getViewData());
    }

    public function testOpenAndInvalidRanges(): void
    {
        static::assertNull($this->submit('2026-12-19', '')->get('to')->getData());
        static::assertFalse($this->submit('2026-12-20', '2026-12-19')->isValid());
        static::assertFalse($this->submit('', 'invalid')->isValid());
    }

    private function submit(string $from, string $to): FormInterface
    {
        return $this->createRangeBuilder()->getForm()->submit(['from' => $from, 'to' => $to]);
    }

    private function createRangeBuilder(): FormBuilderInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory()
            ->createBuilder(DateRangeFilterType::class, null, ['required' => false]);
    }
}

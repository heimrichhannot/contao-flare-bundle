<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Filter\Control;

use HeimrichHannot\FlareBundle\Contract\FilterElement\DateBounds;
use HeimrichHannot\FlareBundle\Contract\FilterElement\DateBoundsContract;
use HeimrichHannot\FlareBundle\Filter\Control\DateRangeFilterControl;
use HeimrichHannot\FlareBundle\Filter\Element\FilterElementInterface;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Filter\FilterEffectBuilderInterface;
use HeimrichHannot\FlareBundle\Filter\Value\DateRangeValue;
use HeimrichHannot\FlareBundle\Filter\Value\ValueInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\Forms;
use Symfony\Contracts\Translation\TranslatorInterface;

final class DateRangeFilterControlTest extends TestCase
{
    use BuildsControlContextsTrait;

    private function control(): DateRangeFilterControl
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new DateRangeFilterControl($translator);
    }

    public function testBoundsAppliedOnlyWithDateBoundsContract(): void
    {
        $ctl = $this->control();

        $plain = $this->newFormBuilder();
        $ctl->buildForm($plain, $this->context($ctl));
        self::assertSame([], $plain->get('from')->getOption('attr'));

        $bounded = new class implements FilterElementInterface, DateBoundsContract {
            public function buildEffect(
                FilterEffectBuilderInterface $builder,
                ElementContext               $context,
                ?ValueInterface              $value,
            ): void {}

            public function getDateBounds(ElementContext $context): DateBounds
            {
                return new DateBounds(new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2025-01-01 00:00:00'));
            }
        };

        $builder = $this->newFormBuilder();
        $ctl->buildForm($builder, $this->context($ctl, [], $bounded));

        foreach (['from', 'to'] as $name) {
            self::assertSame(
                ['min' => '2024-01-01', 'max' => '2024-12-31'],
                $builder->get($name)->getOption('attr'),
            );
        }
    }

    public function testLabelBecomesTheMountsLabel(): void
    {
        $ctl = $this->control();

        $labelled = $this->newFormBuilder();
        $ctl->buildForm($labelled, $this->context($ctl, ['label' => 'Period']));
        self::assertSame(['label' => 'Period'], $labelled->getMountOptions());

        $plain = $this->newFormBuilder();
        $ctl->buildForm($plain, $this->context($ctl));
        self::assertSame([], $plain->getMountOptions());
    }

    public function testOpenBoundIsOmitted(): void
    {
        $ctl = $this->control();
        $element = new class implements FilterElementInterface, DateBoundsContract {
            public function buildEffect(
                FilterEffectBuilderInterface $builder,
                ElementContext               $context,
                ?ValueInterface              $value,
            ): void {}

            public function getDateBounds(ElementContext $context): DateBounds
            {
                return new DateBounds(new \DateTimeImmutable('2024-01-01'));
            }
        };

        $builder = $this->newFormBuilder();
        $ctl->buildForm($builder, $this->context($ctl, [], $element));

        self::assertSame(['min' => '2024-01-01'], $builder->get('from')->getOption('attr'));
    }

    public function testDecodeAndHydrateRoundTrip(): void
    {
        $ctl = $this->control();
        $context = $this->context($ctl);

        $value = $ctl->decode(
            ['from' => new \DateTimeImmutable('2024-03-01'), 'to' => null],
            $context);

        self::assertInstanceOf(DateRangeValue::class, $value);
        self::assertSame('2024-03-01', $value->from->format('Y-m-d'));
        self::assertNull($value->to);

        $data = $ctl->hydrate($value, $context);
        self::assertSame($value->from, $data['from']);
        self::assertNull($data['to']);
    }

    public function testDecodedToCoversItsWholeDay(): void
    {
        $ctl = $this->control();
        $context = $this->context($ctl);
        $berlin = new \DateTimeZone('Europe/Berlin');

        $day = new \DateTimeImmutable('2024-03-05', $berlin);

        $value = $ctl->decode(['from' => $day, 'to' => $day], $context);

        self::assertInstanceOf(DateRangeValue::class, $value);
        self::assertSame($day->getTimestamp(), $value->from->getTimestamp());
        self::assertSame($day->setTime(23, 59, 59)->getTimestamp(), $value->to->getTimestamp());
        self::assertSame('2024-03-05', $ctl->hydrate($value, $context)['to']->setTimezone($berlin)->format('Y-m-d'));
    }

    public function testDecodedToEndsWithTheCalendarDayOnADstChange(): void
    {
        $ctl = $this->control();
        $berlin = new \DateTimeZone('Europe/Berlin');

        // 2024-03-31 has 23 hours in Berlin: +24h from midnight would end at 01:00 of the next day.
        $value = $ctl->decode(['to' => new \DateTimeImmutable('2024-03-31', $berlin)], $this->context($ctl));

        $end = new \DateTimeImmutable('2024-03-31 23:59:59', $berlin);

        self::assertSame($end->getTimestamp(), $value?->to?->getTimestamp());
    }

    public function testDecodeEmptyIsNull(): void
    {
        $ctl = $this->control();
        $context = $this->context($ctl);

        self::assertNull($ctl->decode(['from' => null, 'to' => null], $context));
        self::assertNull($ctl->decode(null, $context));
        self::assertSame(['from' => null, 'to' => null], $ctl->hydrate(null, $context));
    }

    public function testFromAfterToFailsValidation(): void
    {
        $ctl = $this->control();
        $builder = $this->newFormBuilder();
        $ctl->buildForm($builder, $this->context($ctl));

        $listeners = $builder->getDeferredListeners();
        self::assertSame(FormEvents::POST_SUBMIT, $listeners[0][0]);

        $factory = Forms::createFormFactory();
        $form = $factory->createBuilder(FormType::class)
            ->add($builder->get('from'))
            ->add($builder->get('to'))
            ->addEventListener(FormEvents::POST_SUBMIT, $listeners[0][1])
            ->getForm();

        $form->submit(['from' => '2024-05-02', 'to' => '2024-05-01']);

        self::assertCount(1, $form->get('from')->getErrors());
    }

    public function testValidRangePasses(): void
    {
        $ctl = $this->control();
        $builder = $this->newFormBuilder();
        $ctl->buildForm($builder, $this->context($ctl));

        $form = Forms::createFormFactory()->createBuilder(FormType::class)
            ->add($builder->get('from'))
            ->add($builder->get('to'))
            ->addEventListener(FormEvents::POST_SUBMIT, $builder->getDeferredListeners()[0][1])
            ->getForm();

        $form->submit(['from' => '2024-05-01', 'to' => '2024-05-02']);

        self::assertCount(0, $form->get('from')->getErrors());
    }
}

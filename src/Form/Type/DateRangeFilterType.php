<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class DateRangeFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fromMin = $options['from_min']?->format('Y-m-d');

        if (/** @var \DateTimeInterface $fromMax */
            $fromMax = $options['from_max'] ?? null)
        {
            $fromMax = \DateTime::createFromInterface($fromMax);
            $fromMax->modify('-1 second');
            $fromMax = $fromMax->format('Y-m-d');
        }

        $builder->add('from', DateType::class, [
            'widget'    => 'single_text',
            'label'     => 'label.date_range.from',
            'html5'     => true,
            'attr'      => \array_filter([
                'min' => $fromMin,
                'max' => $fromMax,
            ]),
        ]);

        $toMin = $options['to_min']?->format('Y-m-d');
        if (/** @var \DateTimeInterface $toMax */
            $toMax = $options['to_max'] ?? null)
        {
            $toMax = \DateTime::createFromInterface($toMax);
            $toMax->modify('-1 second');
            $toMax = $toMax->format('Y-m-d');
        }

        $builder->add('to', DateType::class, [
            'widget'    => 'single_text',
            'label'     => 'label.date_range.to',
            'html5'     => true,
            'attr'      => \array_filter([
                'min' => $toMin,
                'max' => $toMax,
            ]),
        ]);

        $builder->get('to')->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event): void {
            $date = $event->getData();
            if (!$date instanceof \DateTimeInterface) {
                return;
            }

            // The final hour can repeat or be skipped. Use the second before the next local day.
            $endOfDay = \DateTime::createFromInterface($date);
            $endOfDay->modify('tomorrow');
            $endOfDay->setTimestamp($endOfDay->getTimestamp() - 1);

            $event->setData($endOfDay);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            // custom options
            'from_min'   => null,
            'from_max'   => null,
            'to_min'     => null,
            'to_max'     => null,
            // validation
            'constraints'=> [
                new Callback($this->validateRange(...)),
            ],
        ]);

        // Typen prüfen
        $resolver->setAllowedTypes('from_min', ['null', \DateTimeInterface::class]);
        $resolver->setAllowedTypes('from_max', ['null', \DateTimeInterface::class]);
        $resolver->setAllowedTypes('to_min',   ['null', \DateTimeInterface::class]);
        $resolver->setAllowedTypes('to_max',   ['null', \DateTimeInterface::class]);
    }

    /**
     * Validiert, dass from ≤ to
     *
     * @param array{
     *     from?: \DateTimeInterface,
     *     to?: \DateTimeInterface
     * } $data
     */
    public function validateRange(array $data, ExecutionContextInterface $context): void
    {
        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;

        if ($from && !$from instanceof \DateTimeInterface)
        {
            $context->buildViolation('flare.form.date_range.from_invalid')
                ->atPath('from')
                ->addViolation();
        }

        if ($to && !$to instanceof \DateTimeInterface)
        {
            $context->buildViolation('flare.form.date_range.to_invalid')
                ->atPath('to')
                ->addViolation();
        }

        if ($from && $to && $from > $to)
        {
            $context
                ->buildViolation('flare.form.date_range.to_greater_than_from')
                ->atPath('from')
                ->addViolation();
        }
    }
}
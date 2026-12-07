<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Filter\Control;

use HeimrichHannot\FlareBundle\Config\ConfigBuilder;
use HeimrichHannot\FlareBundle\Contract\FilterElement\DateBoundsContract;
use HeimrichHannot\FlareBundle\Contao\DataContainer\Builder\DcaBuilderInterface;
use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterControl;
use HeimrichHannot\FlareBundle\Filter\ControlContext;
use HeimrichHannot\FlareBundle\Filter\Value\DateRangeValue;
use HeimrichHannot\FlareBundle\Filter\Value\ValueInterface;
use HeimrichHannot\FlareBundle\Form\FilterFormBuilderInterface;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A from/to pair of date inputs. An element implementing {@see DateBoundsContract} restricts them.
 */
#[AsFilterControl(type: self::TYPE)]
class DateRangeFilterControl extends AbstractFilterControl
{
    public const TYPE = 'flare_date_range';

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {}

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->define('label')->default(null)->allowedTypes('string', 'null');
    }

    protected function transformFilterModel(ConfigBuilder $config, FilterModel $model): void
    {
        $config->set('label', $model->ctl_label ?: null);
    }

    public function buildDca(DcaBuilderInterface $builder, DcaContext $context): void
    {
        $builder->palette('{control_legend},ctl_label');
    }

    public function buildForm(FilterFormBuilderInterface $builder, ControlContext $context): void
    {
        $attr = [];

        if ($bounds = $context->tryElement(DateBoundsContract::class)?->getDateBounds($context->forElement()))
        {
            $attr = \array_filter([
                'min' => $bounds->min?->format('Y-m-d'),
                'max' => $bounds->max?->modify('-1 second')->format('Y-m-d'),
            ]);
        }

        foreach (['from', 'to'] as $name)
        {
            $builder->add($name, DateType::class, [
                'widget' => 'single_text',
                'label' => 'label.date_range.' . $name,
                'html5' => true,
                'required' => false,
                'attr' => $attr,
            ]);
        }

        if ($label = $context->get('label')) {
            $builder->setMountOptions(['label' => $label]);
        }

        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->validateRange(...));
    }

    /**
     * The inputs are dates, so the range covers whole days: `from` starts at its midnight, `to` ends with the last
     * second of its calendar day, in the time zone the form read the date in (not 24 hours later, which a day with a
     * daylight saving change does not have).
     *
     * @param array{from?: ?\DateTimeInterface, to?: ?\DateTimeInterface}|null $data The data of the nested
     *   form, keyed by its children.
     */
    public function decode(mixed $data, ControlContext $context): ?DateRangeValue
    {
        if (!\is_array($data)) {
            return null;
        }

        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;

        if ($to instanceof \DateTimeInterface) {
            $to = \DateTimeImmutable::createFromInterface($to)->setTime(23, 59, 59);
        }

        return DateRangeValue::tryFrom($from, $to);
    }

    /**
     * @return array{from: ?\DateTimeImmutable, to: ?\DateTimeImmutable}
     */
    public function hydrate(?ValueInterface $value, ControlContext $context): array
    {
        $value = $this->expectValue($value, DateRangeValue::class);

        return ['from' => $value?->from, 'to' => $value?->to];
    }

    /**
     * Ensures `from` <= `to`.
     */
    private function validateRange(FormEvent $event): void
    {
        $form = $event->getForm();

        $from = $form->has('from') ? $form->get('from')->getData() : null;
        $to = $form->has('to') ? $form->get('to')->getData() : null;

        if ($from instanceof \DateTimeInterface && $to instanceof \DateTimeInterface && $from > $to) {
            $form->get('from')->addError(new FormError(
                $this->translator->trans('flare.form.date_range.to_greater_than_from', [], 'validators'),
            ));
        }
    }
}

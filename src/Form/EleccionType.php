<?php

namespace App\Form;

use App\Entity\Eleccion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EleccionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fecha = ['widget' => 'single_text', 'input' => 'datetime_immutable'];

        $builder
            ->add('institucion', TextType::class, ['label' => 'Institución'])
            ->add('nombre', TextType::class, ['label' => 'Nombre de la elección', 'help' => 'Por ejemplo, Elección de personero.'])
            ->add('anio', IntegerType::class, [
                'label' => 'Año',
                'help' => 'Si lo cambias, los códigos QR ya impresos dejan de servir.',
                'disabled' => $options['hay_votos'],
            ])
            ->add('inicio', DateTimeType::class, $fecha + [
                'label' => 'Inicio de la votación',
                'disabled' => $options['hay_votos'],
            ])
            ->add('fin', DateTimeType::class, $fecha + [
                'label' => 'Cierre de la votación',
                'help' => 'Hora de Colombia. Después del cierre, si ya hay votos, no se puede reabrir.',
                'disabled' => $options['horario_bloqueado'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Eleccion::class, 'hay_votos' => false, 'horario_bloqueado' => false]);
    }
}

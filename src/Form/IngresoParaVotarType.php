<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\NotBlank;

class IngresoParaVotarType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('documento', TextType::class, [
                'attr' => ['autocomplete' => 'off'],
                'constraints' => [new NotBlank(message: 'Escribe tu documento')],
            ])
            ->add('codigo', TextType::class, [
                'label' => 'Código de votación',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 20],
                'constraints' => [new NotBlank(message: 'Escribe tu código de votación')],
            ])
            ->add('Ingresar', SubmitType::class)
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // La página queda abierta toda la jornada y un token vencido impediría votar.
            // El código personal ya evita que otro sitio inicie el voto de un estudiante.
            'csrf_protection' => false,
        ]);
    }
}

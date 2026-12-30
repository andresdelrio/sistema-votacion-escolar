<?php

namespace App\Form;

use App\Entity\Usuario;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class UsuarioType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $nuevo = $options['es_nuevo'];
        $builder
            ->add('nombre', TextType::class, [
                'label' => 'Nombre',
                'empty_data' => '',
                'constraints' => [new NotBlank(message: 'Escribe el nombre.'), new Length(max: 255)],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Correo',
                'empty_data' => '',
                'constraints' => [new NotBlank(message: 'Escribe el correo.'), new Email(message: 'El correo no es válido.'), new Length(max: 180)],
            ])
            ->add('rol', ChoiceType::class, [
                'label' => 'Rol',
                'choices' => Usuario::ROLES,
                'placeholder' => 'Elige un rol',
                'help' => 'El jurado ve la participación. El observador ve también los resultados después del cierre.',
                'constraints' => [new NotBlank(message: 'Elige un rol.')],
                'empty_data' => '',
                'disabled' => $options['es_propia'],
            ])
            ->add('estado', CheckboxType::class, [
                'label' => 'Cuenta activa',
                'required' => false,
                'disabled' => $options['es_propia'],
            ])
            ->add('contrasena', PasswordType::class, [
                'label' => $nuevo ? 'Contraseña' : 'Nueva contraseña (déjala vacía para no cambiarla)',
                'help' => 'Mínimo 12 caracteres.',
                'mapped' => false,
                'required' => $nuevo,
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => [
                    ...($nuevo ? [new NotBlank(message: 'Escribe una contraseña.')] : []),
                    new Length(min: 12, max: 4096, minMessage: 'Usa al menos {{ limit }} caracteres.'),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Usuario::class, 'es_nuevo' => false, 'es_propia' => false]);
    }
}

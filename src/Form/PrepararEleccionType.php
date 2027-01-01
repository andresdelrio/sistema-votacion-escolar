<?php

namespace App\Form;

use App\Entity\Eleccion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\EqualTo;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class PrepararEleccionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fecha = ['widget' => 'single_text', 'input' => 'datetime_immutable'];
        // Sin opción marcada de antemano, para que sea una decisión.
        $eleccion = [
            'mapped' => false,
            'expanded' => true,
            'constraints' => [new NotNull(message: 'Elige una opción.')],
        ];

        $builder
            ->add('nombre', TextType::class, ['label' => 'Nombre de la nueva elección'])
            ->add('anio', IntegerType::class, [
                'label' => 'Año',
                'help' => 'Si cambia el año, hay que imprimir códigos QR nuevos. Si es el mismo, los ya impresos siguen sirviendo.',
            ])
            ->add('inicio', DateTimeType::class, $fecha + [
                'label' => 'Inicio de la votación',
                'help' => 'Hora de Colombia. Puede ser una fecha provisional: se cambia después en Elección.',
                'constraints' => [new Callback(self::validarInicio(...))],
            ])
            ->add('fin', DateTimeType::class, $fecha + ['label' => 'Cierre de la votación'])
            ->add('candidatos', ChoiceType::class, $eleccion + [
                'label' => 'Candidatos actuales',
                'choices' => ['Borrarlos, con sus fotos. El voto en blanco se queda.' => true, 'Conservarlos.' => false],
            ])
            ->add('estudiantes', ChoiceType::class, $eleccion + [
                'label' => 'Estudiantes actuales',
                'help' => 'Para un nuevo año escolar conviene borrarlos: al cargar la lista nueva no se retira a quienes ya no están en el colegio, y podrían votar.',
                'choices' => ['Borrarlos, con sus grupos, para cargar la lista nueva.' => true, 'Conservarlos.' => false],
            ])
            ->add('confirmacion', TextType::class, [
                'label' => sprintf('Escribe «%s» para confirmar', $options['frase']),
                'mapped' => false,
                'attr' => ['autocomplete' => 'off'],
                'constraints' => [
                    new NotBlank(message: 'Escribe la frase para confirmar.'),
                    new EqualTo(value: $options['frase'], message: 'La frase no coincide.'),
                ],
            ])
            ->add('contrasena', PasswordType::class, [
                'label' => 'Tu contraseña',
                'mapped' => false,
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new UserPassword(message: 'La contraseña no es correcta.')],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Eleccion::class]);
        $resolver->setRequired('frase');
    }

    private static function validarInicio(?\DateTimeImmutable $inicio, ExecutionContextInterface $contexto): void
    {
        $ahora = new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota'));
        if ($inicio && $inicio->format('Y-m-d H:i:s') <= $ahora->format('Y-m-d H:i:s')) {
            $contexto->addViolation('Elige una fecha futura, para que la votación no se abra al terminar.');
        }
    }
}

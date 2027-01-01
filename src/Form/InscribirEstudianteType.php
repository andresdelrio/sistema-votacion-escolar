<?php

namespace App\Form;

use App\Service\Estudiante\PrepararDatosEstudianteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

class InscribirEstudianteType extends AbstractType
{
    /** Campos para un grupo que todavía no existe, con el texto que pide cada uno. */
    private const GRUPO_NUEVO = [
        'sede_nueva' => ['Sede', 'Escribe la sede.'],
        'grado_nuevo' => ['Grado', 'Escribe el grado.'],
        'grupo_nuevo' => ['Grupo', 'Escribe el grupo.'],
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nombre', TextType::class, [
                'label' => 'Nombre completo',
                'attr' => ['autocomplete' => 'off'],
                'constraints' => [new NotBlank(message: 'Escribe el nombre.'), new Length(max: 255)],
            ])
            ->add('documento', TextType::class, [
                'label' => 'Documento',
                'help' => 'Puedes escribirlo con o sin puntos.',
                'attr' => ['autocomplete' => 'off'],
                'constraints' => [
                    new NotBlank(message: 'Escribe el documento.'),
                    new Regex('/^[A-Z0-9]+$/D', message: 'El documento solo puede tener números y letras.'),
                    new Length(max: 50),
                ],
            ])
        ;

        if ($options['grupos']) {
            $builder->add('grupo', ChoiceType::class, [
                'label' => 'Grupo',
                'choices' => array_combine($options['grupos'], $options['grupos']),
                'placeholder' => 'Elige el grupo',
                'required' => false,
            ]);
        }

        foreach (self::GRUPO_NUEVO as $campo => [$etiqueta]) {
            $builder->add($campo, TextType::class, [
                'label' => $etiqueta,
                'required' => false,
                'attr' => ['autocomplete' => 'off'],
                'constraints' => [new Length(max: 255)],
            ]);
        }

        // Mismas reglas de limpieza que la carga por archivo.
        $ver = static fn (?string $valor) => $valor;
        $limpiar = static fn (?string $valor) => trim((string) preg_replace('/\s+/u', ' ', (string) $valor));
        foreach (['nombre', ...array_keys(self::GRUPO_NUEVO)] as $campo) {
            $builder->get($campo)->addModelTransformer(new CallbackTransformer($ver, $limpiar));
        }
        $builder->get('documento')->addModelTransformer(new CallbackTransformer(
            $ver,
            static fn (?string $valor) => PrepararDatosEstudianteService::normalizarDocumento($limpiar($valor)),
        ));

        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->validarGrupo(...));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['grupos' => []]);
        $resolver->setAllowedTypes('grupos', 'string[]');
    }

    /** Se elige un grupo de la lista o se escriben los tres datos de uno nuevo. */
    private function validarGrupo(FormEvent $evento): void
    {
        $form = $evento->getForm();
        if ($form->has('grupo') && !$form->get('grupo')->isSynchronized()) {
            return;
        }

        $elegido = $form->has('grupo') ? $form->get('grupo')->getData() : null;
        $vacios = array_filter(array_keys(self::GRUPO_NUEVO), static fn (string $campo) => '' === (string) $form->get($campo)->getData());
        $escribioNuevo = count($vacios) < count(self::GRUPO_NUEVO);

        if ($elegido) {
            if ($escribioNuevo) {
                $form->get('grupo')->addError(new FormError('Elige un grupo de la lista o escribe uno nuevo, no los dos.'));
            }
        } elseif (!$escribioNuevo && $form->has('grupo')) {
            $form->get('grupo')->addError(new FormError('Elige el grupo o escribe uno nuevo.'));
        } else {
            foreach ($vacios as $campo) {
                $form->get($campo)->addError(new FormError(self::GRUPO_NUEVO[$campo][1]));
            }
        }
    }
}

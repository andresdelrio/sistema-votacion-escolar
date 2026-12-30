<?php

namespace App\Form;

use App\Entity\Candidato;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Validator\Constraints\Image;

class CargarCandidatoType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nombre', TextType::class, [
                'label' => 'Nombre del candidato',
                'help' => 'Ingrese el nombre del candidato',
                'required' => true,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('documento', IntegerType::class, [
                'label' => 'Documento de identidad',
                'help' => 'Ingrese el número de documento de identidad del candidato',
                'required' => true,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('eslogan', TextType::class, [
                'label' => 'Eslogan',
                'help' => 'Ingrese el eslogan del candidato',
                'required' => true,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('imagen', FileType::class, [
                'label' => 'Imagen del candidato',
                'help' => 'Foto JPG, PNG, WebP o BMP. Se reduce automáticamente.',
                'required' => true,
                'attr' => ['class' => 'form-control', 'accept' => 'image/jpeg,image/png,image/webp,image/bmp'],
                'constraints' => [
                    new Image([
                        'maxSize' => '8M',
                        'maxPixels' => 16_000_000,
                        'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'image/bmp', 'image/x-ms-bmp'],
                        'maxSizeMessage' => 'La foto pesa demasiado. El máximo es {{ limit }} {{ suffix }}.',
                        'maxPixelsMessage' => 'La foto es demasiado grande. Usa una de hasta 16 megapíxeles.',
                        'mimeTypesMessage' => 'Sube una foto JPG, PNG, WebP o BMP.',
                    ]),
                ],
            ])
            ->add('Guardar', SubmitType::class, [
                'attr' => ['class' => 'btn btn-primary'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Candidato::class,
        ]);
    }
}

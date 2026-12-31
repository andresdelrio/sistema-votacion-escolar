<?php

namespace App\Form;

use App\Entity\Candidato;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

class CandidatoType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('numero', IntegerType::class, [
                'label' => 'Número en el tarjetón',
                'constraints' => [new NotBlank(message: 'Escribe el número.'), new Range(min: 1, max: 999)],
                'attr' => ['min' => 1],
            ])
            ->add('nombre', TextType::class, [
                'label' => 'Nombre',
                'empty_data' => '',
                'constraints' => [new NotBlank(message: 'Escribe el nombre.'), new Length(max: 255)],
            ])
            ->add('documento', TextType::class, [
                'label' => 'Documento de identidad',
                'constraints' => [new NotBlank(message: 'Escribe el documento.'), new Length(max: 255)],
            ])
            ->add('eslogan', TextType::class, [
                'label' => 'Eslogan',
                'required' => false,
                'constraints' => [new Length(max: 255)],
            ])
            ->add('imagen', FileType::class, [
                'label' => $options['con_foto'] ? 'Cambiar la foto' : 'Foto',
                'mapped' => false,
                'help' => 'Foto JPG, PNG, WebP o BMP. Se reduce automáticamente.',
                'required' => !$options['con_foto'],
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp,image/bmp'],
                'constraints' => [
                    ...($options['con_foto'] ? [] : [new NotBlank(message: 'Sube una foto.')]),
                    new Image([
                        'maxSize' => '8M',
                        'maxPixels' => 16_000_000,
                        'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'image/bmp', 'image/x-ms-bmp'],
                        'detectCorrupted' => true,
                        'corruptedMessage' => 'La foto está dañada. Prueba con otra.',
                        'maxSizeMessage' => 'La foto pesa demasiado. El máximo es {{ limit }} {{ suffix }}.',
                        'maxPixelsMessage' => 'La foto es demasiado grande. Usa una de hasta 16 megapíxeles.',
                        'mimeTypesMessage' => 'Sube una foto JPG, PNG, WebP o BMP.',
                    ]),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Candidato::class,
            'con_foto' => false,
        ]);
    }
}

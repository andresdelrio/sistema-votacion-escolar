<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\NotBlank;

class EscudoType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('imagen', FileType::class, [
            'label' => 'Imagen del escudo',
            'help' => 'JPG, PNG o WebP. Se ve mejor un PNG con fondo transparente. Se reduce automáticamente.',
            'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            'constraints' => [
                new NotBlank(message: 'Elige una imagen.'),
                new Image([
                    'maxSize' => '8Mi',
                    'binaryFormat' => true, // Así el límite de PHP se lee «2 MiB» y no en bytes.
                    'maxPixels' => 16_000_000,
                    'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp'],
                    'detectCorrupted' => true,
                    'corruptedMessage' => 'La imagen está dañada. Prueba con otra.',
                    'uploadIniSizeErrorMessage' => 'La imagen pesa demasiado. El máximo es {{ limit }} {{ suffix }}.',
                    'maxSizeMessage' => 'La imagen pesa demasiado. El máximo es {{ limit }} {{ suffix }}.',
                    'maxPixelsMessage' => 'La imagen es demasiado grande. Usa una de hasta 16 megapíxeles.',
                    'mimeTypesMessage' => 'Sube una imagen JPG, PNG o WebP.',
                ]),
            ],
        ]);
    }
}

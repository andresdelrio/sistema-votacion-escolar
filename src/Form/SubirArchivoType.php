<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;

class SubirArchivoType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'Archivo de estudiantes (.xlsx o .csv)',
                'mapped' => false,
                'attr' => ['accept' => '.xlsx,.csv'],
                'required' => true,
                'constraints' => [
                    // El contenido lo valida LeerArchivoService, que explica cada problema.
                    new File(maxSize: '1024k'),
                ],
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'Revisar archivo',
                'attr' => [
                    'class' => 'btn btn-primary'
                ]
            ])
        ;
    }


    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // Configure your form options here
        ]);
    }
}

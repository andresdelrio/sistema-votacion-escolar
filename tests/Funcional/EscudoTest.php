<?php

namespace App\Tests\Funcional;

use App\Entity\Usuario;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;

final class EscudoTest extends CasoFuncional
{
    private string $directorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directorio = static::getContainer()->getParameter('directorio_escudo');
        self::assertStringEndsWith('/var/test-uploads', $this->directorio);
        (new Filesystem())->remove($this->directorio);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directorio);
        parent::tearDown();
    }

    public function testSubirCambiarYQuitarElEscudo(): void
    {
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/');
        self::assertSelectorNotExists('.ingreso-escudo');

        $this->subir($this->imagen('png', 1200, 800));
        self::assertResponseRedirects('/eleccion/escudo');
        [$ancho, $alto, $tipo] = getimagesize($this->directorio.'/Escudo.png');
        self::assertSame([600, 400, \IMAGETYPE_PNG], [$ancho, $alto, $tipo]);
        // La esquina transparente se conserva.
        $guardada = imagecreatefrompng($this->directorio.'/Escudo.png');
        self::assertSame(127, imagecolorsforindex($guardada, imagecolorat($guardada, 0, 0))['alpha']);

        foreach (['/' => '.ingreso-escudo', '/eleccion/escudo' => '.escudo'] as $ruta => $selector) {
            $src = $this->cliente->request('GET', $ruta)->filter('img'.$selector)->attr('src');
            self::assertMatchesRegularExpression('~^/uploads/Escudo\.png\?v=\d+$~', $src);
        }

        $this->cliente->request('GET', '/actas/apertura');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/Subtype /Image', $this->cliente->getResponse()->getContent());

        // Otro formato reemplaza al anterior, sin dejar archivos sueltos.
        $this->subir($this->imagen('jpg', 50, 80));
        [$ancho, $alto, $tipo] = getimagesize($this->directorio.'/Escudo.png');
        self::assertSame([50, 80, \IMAGETYPE_PNG], [$ancho, $alto, $tipo]);
        self::assertSame(['Escudo.png'], array_values(array_diff(scandir($this->directorio), ['.', '..'])));

        $this->cliente->followRedirect();
        $this->cliente->submitForm('Sí, quitar');
        self::assertResponseRedirects('/eleccion/escudo');
        self::assertFileDoesNotExist($this->directorio.'/Escudo.png');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function archivosRechazados(): iterable
    {
        yield 'código PHP con nombre de imagen' => ['<?php echo 1;', 'png', 'Sube una imagen JPG, PNG o WebP.'];
        yield 'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'svg', 'Sube una imagen JPG, PNG o WebP.'];
        yield 'imagen dañada' => [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9'), 'png', 'La imagen está dañada'];
    }

    #[DataProvider('archivosRechazados')]
    public function testUnArchivoInvalidoNoReemplazaElEscudo(string $contenido, string $extension, string $mensaje): void
    {
        $this->ingresarComoAdministrador();
        $this->subir($this->imagen('png', 30, 30));
        $antes = md5_file($this->directorio.'/Escudo.png');

        $archivo = $this->temporal($extension);
        file_put_contents($archivo, $contenido);
        $this->subir($archivo);

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form', $mensaje);
        self::assertSame($antes, md5_file($this->directorio.'/Escudo.png'));
    }

    public function testSiNoSePuedeGuardarLoExplica(): void
    {
        $this->ingresarComoAdministrador();
        // Un archivo en el lugar de la carpeta impide escribir en ella.
        (new Filesystem())->dumpFile($this->directorio, '');

        $this->subir($this->imagen('png', 30, 30));

        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'No se pudo cambiar el escudo');
    }

    public function testSoloElAdministradorLoCambia(): void
    {
        $this->ingresarComoAdministrador();
        $this->subir($this->imagen('png', 30, 30));
        $this->cliente->request('POST', '/eleccion/escudo/quitar', ['_token' => 'falso']);
        self::assertFileExists($this->directorio.'/Escudo.png');

        $em = $this->em();
        $jurado = (new Usuario())->setEmail('jurado@example.com')->setNombre('Jurado')->setPassword('sin-uso')->setRoles(['ROLE_JURADO'])->setEstado(true);
        $em->persist($jurado);
        $em->flush();
        $this->cliente->loginUser($jurado);
        foreach (['GET' => '/eleccion/escudo', 'POST' => '/eleccion/escudo/quitar'] as $metodo => $ruta) {
            $this->cliente->request($metodo, $ruta);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertFileExists($this->directorio.'/Escudo.png');
    }

    private function subir(string $archivo): void
    {
        $formulario = $this->cliente->request('GET', '/eleccion/escudo')->selectButton('Guardar escudo')->form();
        $formulario['escudo[imagen]']->upload($archivo);
        $this->cliente->submit($formulario);
        unlink($archivo);
    }

    private function imagen(string $formato, int $ancho, int $alto): string
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 0, 0, 0, 127));
        $archivo = $this->temporal($formato);
        'png' === $formato ? imagepng($imagen, $archivo) : imagejpeg($imagen, $archivo);

        return $archivo;
    }

    private function temporal(string $extension): string
    {
        return sys_get_temp_dir().'/escudo-'.bin2hex(random_bytes(4)).'.'.$extension;
    }
}

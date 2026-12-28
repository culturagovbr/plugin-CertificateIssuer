<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use MapasCulturais\Entities\File;

/** Arte de fundo e imagens do certificado ficam privadas para quem não controla a oportunidade. */
class FilePrivacyTest extends TestCase
{
    static function grupos(): array
    {
        return [
            'arte de fundo' => [Plugin::FILE_GROUP],
            'imagens dos blocos' => [Plugin::IMAGES_GROUP],
        ];
    }

    /** @dataProvider grupos */
    function testNascePrivadaNaOportunidadePublicada(string $group)
    {
        $this->cenario();

        $file = $this->enviarImagem($group);

        $this->assertTrue($file->private);
        $this->assertFalse($this->podeVer($file, null));
        $this->assertFalse($this->podeVer($file, $this->inscrito));
        $this->assertTrue($this->podeVer($file, $this->gestor));
    }

    /** @dataProvider grupos */
    function testContinuaPrivadaAoPublicarDeNovo(string $group)
    {
        $this->cenario();
        $file = $this->enviarImagem($group);

        $this->app->disableAccessControl();
        $opportunity = $this->opportunity->refreshed();
        $opportunity->unpublish(true);
        $opportunity->publish(true);
        $this->app->enableAccessControl();

        $this->assertTrue($this->app->repo('File')->find($file->id)->private);
    }

    /** @dataProvider grupos */
    function testContinuaPrivadaAoDesarquivar(string $group)
    {
        $this->cenario();
        $file = $this->enviarImagem($group);

        $this->app->disableAccessControl();
        $opportunity = $this->opportunity->refreshed();
        $opportunity->archive(true);
        $opportunity->unarchive(true);
        $this->app->enableAccessControl();

        $this->assertTrue($this->app->repo('File')->find($file->id)->private);
    }

    function testOutrosArquivosDaOportunidadeSeguemOCore()
    {
        $this->cenario();
        $file = $this->enviarImagem('avatar');

        $this->assertFalse($file->private);
    }

    private function podeVer(File $file, ?\MapasCulturais\Entities\User $user): bool
    {
        if ($user) {
            $this->login($user);
        } else {
            $this->logout();
        }

        return $this->app->repo('File')->find($file->id)->canUser('view');
    }
}

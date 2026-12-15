<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use MapasCulturais\Hooks;

/** Plugin desligado na configuração: as telas somem e as proteções dos dados continuam. */
class PluginDisabledTest extends TestCase
{
    /** Controladores registrados só com o plugin ligado. */
    const CONTROLLERS = [Plugin::CONTROLLER, Plugin::ACCESS_CONTROLLER, Plugin::DESIGN_CONTROLLER];

    const SCREENS = [
        'GET(panel.' . Plugin::PANEL . ')',
        'template(opportunity.edit.tabs):end',
        'template(registration.view.single-tab):end',
        'panel.nav',
    ];

    const PROTECTIONS = [
        'entity(Opportunity).save:before',
        'entity(Opportunity).publish:after',
        'entity(Opportunity).file(img:' . Plugin::BACKGROUND_TRANSFORMATION . ').insert:before',
        'entity(Opportunity).file(img:' . Plugin::IMAGE_TRANSFORMATION . ').insert:before',
        'ALL(opportunity.duplicate):before',
        'ALL(opportunity.generatemodel):before',
        'ALL(opportunity.generateopportunity):before',
    ];

    function testLigadoEOPadrao()
    {
        $this->assertSame(array_merge(self::SCREENS, self::PROTECTIONS), $this->ganchos([]));
    }

    function testDesligadoMantemSoAsProtecoes()
    {
        $this->assertSame(self::PROTECTIONS, $this->ganchos(['enabled' => false]));
    }

    function testRotasSoComOPluginLigado()
    {
        $this->assertSame(self::CONTROLLERS, $this->rotas(['enabled' => true]));
        $this->assertSame([], $this->rotas(['enabled' => false]));
    }

    /** Controladores que o plugin registra com a configuração. */
    private function rotas(array $config): array
    {
        $property = new \ReflectionProperty($this->app, '_register');
        $register = $property->getValue($this->app);
        $hooks = $this->app->hooks;
        $this->app->hooks = new Hooks($this->app);

        $empty = $register;
        foreach (self::CONTROLLERS as $controller) {
            unset($empty['controllers'][$controller]);
        }
        $property->setValue($this->app, $empty);

        try {
            (new Plugin($config))->register();

            return array_values(array_intersect(
                self::CONTROLLERS,
                array_keys($this->app->getRegisteredControllers())
            ));
        } finally {
            $property->setValue($this->app, $register);
            $this->app->hooks = $hooks;
        }
    }

    /** Ganchos que o plugin registra com a configuração, numa pilha de ganchos própria. */
    private function ganchos(array $config): array
    {
        $hooks = $this->app->hooks;
        $this->app->hooks = new Hooks($this->app);

        try {
            new Plugin($config);

            return array_values(array_filter(
                array_merge(self::SCREENS, self::PROTECTIONS),
                fn($name) => $this->app->getHooks($name)
            ));
        } finally {
            $this->app->hooks = $hooks;
        }
    }
}

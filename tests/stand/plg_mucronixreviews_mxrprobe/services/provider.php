<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Mucronix\Plugin\Mucronixreviews\Mxrprobe\Extension\Mxrprobe;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(Mxrprobe::class, function () {
                $plugin = new Mxrprobe((array) PluginHelper::getPlugin('mucronixreviews', 'mxrprobe'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            })
        );
    }
};

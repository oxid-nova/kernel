<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Plugin;

use OxidNova\Kernel\Plugin\PluginState;
use OxidNova\Kernel\Plugin\TransitionRefused;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The states of a plugin and the changes between them (architecture document, section 9.6.2).
 */
final class PluginStateMachineTest extends TestCase
{
    public function testInstalledPluginCanBeEnabledDisabledAndEnabledAgain(): void
    {
        $enabled = PluginState::Installed->enabled();
        $disabled = $enabled->disabled();

        self::assertSame(PluginState::Enabled, $enabled);
        self::assertSame(PluginState::Disabled, $disabled);
        self::assertSame(PluginState::Enabled, $disabled->enabled());
    }

    /**
     * @param 'enabled'|'disabled' $change
     */
    #[DataProvider('changesThatTheDiagramDoesNotShow')]
    public function testChangeThatTheDiagramDoesNotShowIsRefused(PluginState $from, string $change): void
    {
        $this->expectException(TransitionRefused::class);

        $from->$change();
    }

    /**
     * @return iterable<string, array{PluginState, string}>
     */
    public static function changesThatTheDiagramDoesNotShow(): iterable
    {
        yield 'enable an enabled plugin' => [PluginState::Enabled, 'enabled'];
        yield 'disable an installed plugin' => [PluginState::Installed, 'disabled'];
        yield 'disable a disabled plugin' => [PluginState::Disabled, 'disabled'];
    }

    public function testOnlyAnEnabledPluginIsActive(): void
    {
        self::assertTrue(PluginState::Enabled->isActive());
        self::assertFalse(PluginState::Installed->isActive());
        self::assertFalse(PluginState::Disabled->isActive());
    }

    public function testStateHasTheNameOfTheContract(): void
    {
        self::assertSame(['installed', 'enabled', 'disabled'], array_column(PluginState::cases(), 'value'));
    }
}

<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Composer;

use Bluenostrum\Rector\Composer\Commands;
use Bluenostrum\Rector\Composer\Plugin;
use Bluenostrum\Rector\Composer\RectorCommand;
use Composer\Composer;
use Composer\IO\NullIO;
use Composer\Plugin\Capability\CommandProvider;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function array_map;
use function get_debug_type;

#[CoversClass(Plugin::class)]
#[CoversClass(Commands::class)]
final class PluginTest extends TestCase
{
    #[TestDox('The plugin provides the rector command, and nothing on activation')]
    public function testProvidesTheRectorCommand(): void
    {
        $plugin = new Plugin();

        $composer = new Composer();

        $plugin->activate($composer, new NullIO());

        $plugin->deactivate($composer, new NullIO());

        $plugin->uninstall($composer, new NullIO());

        Assert::assertSame([CommandProvider::class => Commands::class], $plugin->getCapabilities());

        Assert::assertSame(
            [RectorCommand::class],
            array_map(get_debug_type(...), new Commands()->getCommands()),
        );

        Assert::assertSame('rector', new RectorCommand()->getName());
    }
}

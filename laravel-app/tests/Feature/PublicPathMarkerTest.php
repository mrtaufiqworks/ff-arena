<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PublicPathMarkerTest extends TestCase
{
    #[Test] public function public_path_marker_moves_public_folder_for_web_cli_and_config(): void
    {
        $marker = base_path('.public_path');
        $this->assertFileDoesNotExist($marker, 'A real .public_path exists in the project; refusing to overwrite it.');
        $dir = sys_get_temp_dir().'/ff_public_'.uniqid();
        mkdir($dir);
        file_put_contents($marker, $dir."\n");
        $original = \Illuminate\Container\Container::getInstance();
        try {
            $app = require base_path('bootstrap/app.php');
            $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $this->assertSame($dir, $app->publicPath());
            $this->assertSame($dir.'/uploads', $app['config']->get('filesystems.disks.public.root'));
        } finally {
            @unlink($marker);
            @rmdir($dir);
        }
        try {
            $app = require base_path('bootstrap/app.php');
            $this->assertSame(base_path('public'), $app->publicPath());
        } finally {
            \Illuminate\Container\Container::setInstance($original);
            \Illuminate\Support\Facades\Facade::setFacadeApplication($original);
            \Illuminate\Support\Facades\Facade::clearResolvedInstances();
        }
    }
}

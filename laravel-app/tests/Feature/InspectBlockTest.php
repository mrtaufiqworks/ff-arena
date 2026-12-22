<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InspectBlockTest extends TestCase
{
    #[Test] public function block_inspect_flag_is_on_by_default_and_can_be_switched_off(): void
    {
        $this->get('/')->assertOk()->assertSee('data-no-inspect="1"', false);
        $this->tournament->putSetting('block_inspect', false);
        app()->forgetInstance(\App\Services\CurrentTournament::class);
        $this->get('/')->assertOk()->assertDontSee('data-no-inspect', false);
    }
}

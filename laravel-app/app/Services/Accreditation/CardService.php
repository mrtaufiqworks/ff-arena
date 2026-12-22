<?php

namespace App\Services\Accreditation;

use App\Enums\CardStatus;
use App\Enums\PlayerStatus;
use App\Enums\SquadStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Player;
use App\Models\PlayerCard;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Integration\DocumentService;
use App\Services\Vault\PrivateDataStore;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Digital Player Cards (spec §16). A preliminary card is visible before
 * approval with a PENDING watermark and no QR. The QR credential activates
 * only when every condition in canActivate() holds.
 */
class CardService
{
    /** Card size 86 × 54 mm (ID-1) rendered at 300 dpi for PNG. */
    private const PNG_W = 1016;

    private const PNG_H = 638;

    public function __construct(
        private readonly QrCredentialService $qr,
        private readonly DocumentService $docs,
        private readonly PrivateDataStore $vault,
        private readonly AuditLogger $audit,
    ) {}

    public function ensureCard(Player $player): PlayerCard
    {
        $card = PlayerCard::where('player_id', $player->id)->first() ?? new PlayerCard;
        if (! $card->exists) {
            $card->forceFill(['player_id' => $player->id, 'status' => CardStatus::PENDING, 'current_version' => 0])->save();
        }

        return $card;
    }

    /** @return list<string> reasons the official credential cannot be active (empty = OK) */
    public function activationBlockers(Player $player): array
    {
        $team = $player->team;
        $r = [];
        if ($player->status !== PlayerStatus::APPROVED) {
            $r[] = __('cards.block_player');
        }
        if (! $team->isApprovedAndPaid()) {
            $r[] = __('cards.block_team');
        }
        if ($team->squad?->status !== SquadStatus::LOCKED) {
            $r[] = __('cards.block_squad');
        }
        if ($player->sync_status !== 'SYNCED' || ! $player->photo || $player->photo->sync_status !== 'SYNCED') {
            $r[] = __('cards.block_sync');
        }

        return $r;
    }

    /** Activate (issue QR) for every eligible player of a locked squad. Returns count activated. */
    public function activateTeam(Team $team, ?User $by): int
    {
        $n = 0;
        foreach ($team->players()->where('status', PlayerStatus::APPROVED->value)->with(['photo', 'team.squad'])->get() as $p) {
            if ($this->activationBlockers($p) !== []) {
                continue;
            }
            $card = $this->ensureCard($p);
            if ($card->status !== CardStatus::ACTIVE || ! $this->qr->current($card)) {
                $this->qr->issue($card, $by, 'activated');
                $n++;
            }
        }

        return $n;
    }

    public function regenerate(PlayerCard $card, ?User $by): void
    {
        if ($blockers = $this->activationBlockers($card->player)) {
            throw new BusinessRuleException($blockers[0]);
        }
        $this->qr->issue($card, $by, 'regenerated');
    }

    public function setStatus(PlayerCard $card, CardStatus $to, string $reason): void
    {
        DB::transaction(function () use ($card, $to, $reason) {
            $card = PlayerCard::lockForUpdate()->find($card->id);
            $card->status->assertTransitionTo($to);
            $from = $card->status->value;
            $card->forceFill(['status' => $to])->save();
            if (in_array($to, [CardStatus::REVOKED, CardStatus::SUSPENDED, CardStatus::EXPIRED], true)) {
                $this->qr->revokeAll($card, $reason);
            }
            $this->audit->log('card.status_changed', 'player_card', $card->id, ['status' => $from], ['status' => $to->value], $reason);
        });
        if ($to === CardStatus::ACTIVE) {
            $this->regenerate($card->fresh(), auth()->user());
        }
    }

    /** Called when a player leaves the active squad (released, suspended, disqualified). */
    public function revokeForPlayer(Player $player, string $reason, CardStatus $to = CardStatus::REVOKED): void
    {
        $card = PlayerCard::where('player_id', $player->id)->first();
        if ($card && in_array($card->status, [CardStatus::ACTIVE, CardStatus::PENDING, CardStatus::SUSPENDED], true) && $card->status->canTransitionTo($to)) {
            $card->forceFill(['status' => $to])->save();
            $this->qr->revokeAll($card, $reason);
        }
    }

    /** Everything a card needs, private fields fetched from the vault only at render time. */
    public function cardData(Player $player): array
    {
        $player->loadMissing(['team.school', 'tournament', 'photo', 'card']);
        $private = $this->vault->get('PRIVATE_PLAYERS', $player->id);
        $card = $player->card;
        $active = $card && $card->status === CardStatus::ACTIVE && $this->activationBlockers($player) === [];
        $credential = $active ? $this->qr->current($card) : null;
        $photo = null;
        if ($player->photo) {
            try {
                $photo = $this->docs->read($player->photo);
            } catch (\Throwable) {
            }
        }

        return [
            'player' => $player,
            'name' => $private['full_name'] ?? $player->code,
            'team' => $player->team->name,
            'school' => $player->team->school?->name,
            'tournament' => $player->tournament,
            'photo' => $photo,
            'photo_mime' => $player->photo?->mime ?? 'image/jpeg',
            'active' => $active && $credential !== null,
            'status' => $card?->status?->value ?? 'PENDING',
            'credential' => $credential ? $this->qr->credentialFor($credential) : null,
            'version' => $credential?->version,
        ];
    }

    public function qrPng(array $d, int $size = 360): ?string
    {
        return $d['credential'] ? $this->qr->pngFor($d['credential'], $size) : null;
    }

    /** Printable PDF of one or more cards (86 × 54 mm each, 2 × 5 per A4 for bulk). */
    public function pdf(Collection $players): string
    {
        $cards = $players->map(fn ($p) => $this->cardData($p))->map(function ($d) {
            $d['photo_uri'] = $d['photo'] ? 'data:'.$d['photo_mime'].';base64,'.base64_encode($d['photo']) : null;
            $d['qr_uri'] = ($png = $this->qrPng($d, 300)) ? 'data:image/png;base64,'.base64_encode($png) : null;
            unset($d['photo']);

            return $d;
        });
        $opts = new Options;
        $opts->setIsRemoteEnabled(false);
        $opts->setIsPhpEnabled(false);
        $opts->setIsJavascriptEnabled(false);
        $opts->setDefaultFont('DejaVu Sans');
        $opts->setChroot([resource_path('views/pdf')]);
        $dompdf = new Dompdf($opts);
        $single = $cards->count() === 1;
        $dompdf->loadHtml(view('pdf.cards', ['cards' => $cards, 'single' => $single])->render());
        $dompdf->setPaper($single ? [0, 0, 243.78, 153.07] : 'A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /** PNG rendering with GD (no browser required on the server). */
    public function png(Player $player): string
    {
        $d = $this->cardData($player);
        $W = self::PNG_W;
        $H = self::PNG_H;
        $img = imagecreatetruecolor($W, $H);
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 20, 20, 20);
        $grey = imagecolorallocate($img, 100, 100, 100);
        imagefilledrectangle($img, 0, 0, $W, $H, $white);
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $bold = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');

        // Tournament band.
        $palette = [[228, 54, 43], [242, 140, 40], [245, 196, 0], [30, 158, 90], [31, 95, 214], [107, 63, 160], [95, 211, 179]];
        $bw = (int) ceil($W / 14);
        for ($i = 0; $i < 14; $i++) {
            [$r, $g, $b] = $palette[$i % 7];
            imagefilledrectangle($img, $i * $bw, 0, ($i + 1) * $bw, 22, imagecolorallocate($img, $r, $g, $b));
        }
        imagettftext($img, 30, 0, 36, 80, $ink, $bold, mb_strtoupper($d['tournament']->name));
        imagettftext($img, 17, 0, 36, 112, $grey, $font, __('cards.official_card').' · '.$d['tournament']->tournament_date->format('d M Y'));

        // Photo 3:4.
        $px = 36;
        $py = 140;
        $pw = 270;
        $ph = 360;
        imagefilledrectangle($img, $px, $py, $px + $pw, $py + $ph, imagecolorallocate($img, 235, 232, 224));
        if ($d['photo'] && ($src = @imagecreatefromstring($d['photo']))) {
            $sw = imagesx($src);
            $sh = imagesy($src);
            $scale = max($pw / $sw, $ph / $sh);
            $cw = (int) ($pw / $scale);
            $ch = (int) ($ph / $scale);
            imagecopyresampled($img, $src, $px, $py, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $pw, $ph, $cw, $ch);
        }

        $x = 336;
        $this->fitText($img, $d['name'], $bold, 30, 20, $x, 175, 640 - ($d['active'] ? 0 : 0), $ink);
        imagettftext($img, 18, 0, $x, 215, $grey, $font, $d['player']->code);
        $this->fitText($img, $d['team'], $bold, 22, 14, $x, 262, 420, $ink);
        $this->fitText($img, (string) $d['school'], $font, 16, 11, $x, 292, 420, $grey);
        $rows = [
            [__('cards.category'), __('status.'.$d['player']->category->value)],
            [__('cards.birth_year'), (string) $d['player']->birth_year],
            [__('cards.home'), (string) $d['player']->home_jersey],
            [__('cards.away'), (string) $d['player']->away_effective],
        ];
        $yy = 345;
        foreach ($rows as [$k, $v]) {
            imagettftext($img, 14, 0, $x, $yy, $grey, $font, mb_strtoupper($k));
            imagettftext($img, 24, 0, $x + 175, $yy + 2, $ink, $bold, $v);
            $yy += 44;
        }
        $statusText = $d['active'] ? __('cards.status_valid') : __('cards.status_pending');
        $statusColor = $d['active'] ? imagecolorallocate($img, 20, 108, 62) : imagecolorallocate($img, 179, 38, 30);
        imagettftext($img, 18, 0, $px, 560, $statusColor, $bold, mb_strtoupper($statusText));

        if ($d['active'] && ($qr = $this->qrPng($d, 260)) && ($q = imagecreatefromstring($qr))) {
            imagecopy($img, $q, $W - 290, $H - 330, 0, 0, imagesx($q), imagesy($q));
            imagettftext($img, 11, 0, $W - 286, $H - 50, $grey, $font, 'v'.$d['version']);
        } else {
            // Clear PENDING watermark, no QR.
            $wm = imagecolorallocatealpha($img, 179, 38, 30, 95);
            imagettftext($img, 92, 20, 300, 560, $wm, $bold, __('cards.watermark'));
        }

        ob_start();
        imagepng($img, null, 6);

        return (string) ob_get_clean();
    }

    private function fitText($img, string $text, string $font, int $max, int $min, int $x, int $y, int $width, int $color): void
    {
        $size = $max;
        while ($size > $min) {
            $box = imagettfbbox($size, 0, $font, $text);
            if (($box[2] - $box[0]) <= $width) {
                break;
            }
            $size--;
        }
        imagettftext($img, $size, 0, $x, $y, $color, $font, $text);
    }
}

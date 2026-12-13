<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Message;
use App\Models\Notification;

final class NotificationController extends Controller
{
    public function index(Request $r): Response
    {
        $u = $r->utilisateur();
        return $this->ok([
            'notifications' => Notification::pour($u, 50),
            'nonLues' => Notification::nonLues($u),
            'messagesNonLus' => Message::nonLus($u),
        ]);
    }

    /** PATCH /notifications/{id}/lecture — uniquement ses propres notifications. */
    public function lire(Request $r): Response
    {
        $u = $r->utilisateur();
        $id = $r->paramId();
        if (!Notification::appartientA($id, $u)) {
            throw HttpException::notFound('Notification introuvable.');
        }
        Notification::marquerLue($id);
        return $this->ok(['nonLues' => Notification::nonLues($u)]);
    }

    public function toutLire(Request $r): Response
    {
        $u = $r->utilisateur();
        $n = Notification::marquerToutesLues($u);
        return $this->ok(['nonLues' => 0], "$n notification(s) marquée(s) comme lue(s).");
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\App;
use Arris\Presenter\Template;

final class HomeController
{
    public function index(): void
    {
        $app = App::boot();

        $template = $app->presenter();
        $template->setTemplate('pages/home.tpl');
        $template->setRenderType(Template::CONTENT_TYPE_HTML);
        $template->assign([
            'title' => $app->getConfig('app.name', 'RALPH'),
        ]);

        echo $template->render();
    }
}

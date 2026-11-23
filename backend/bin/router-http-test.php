
<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Core\Controller;
use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Router;

class TestController extends Controller
{
    public function index(): void
    {
        $this->success(
            'Le contrôleur fonctionne correctement.',
            [
                'methode' => $this->getRequest()->getMethod(),
                'uri' => $this->getRequest()->getUri(),
                'parametres' => $this->getRequest()->getQueryParams()
            ]
        );
    }
}

$request = new Request();
$router = new Router($request);

$router->get('/test', function (Request $request) {
    $controller = new TestController($request);
    $controller->index();
});

$router->dispatch();

<?php

namespace App\Console\Commands;

use Amp\Http\Server\DefaultErrorHandler;
use Amp\Http\Server\SocketHttpServer;
use Amp\Websocket\Server\AllowOriginAcceptor;
use Amp\Websocket\Server\Websocket;
use Amp\Websocket\Server\WebsocketClientGateway;
use App\Football\FootballRelay;
use Illuminate\Console\Command;

class FootballLive extends Command
{
    protected $signature = 'football:live';

    protected $description = 'Stream live football scores and selected match details to the app';

    public function handle(): int
    {
        if (! config('football.key')) {
            $this->error('Set SPORTS_API_KEY in backend/.env.');

            return self::FAILURE;
        }
        $relay = new FootballRelay(new WebsocketClientGateway);
        if (! $relay->count()) {
            $this->error('No fixture directory. Run php artisan football:fixtures first.');

            return self::FAILURE;
        }
        $logger = logger();
        $server = SocketHttpServer::createForDirectAccess($logger);
        $server->expose(config('football.listen'));
        $acceptor = new AllowOriginAcceptor([...config('football.origins'), null]);
        $server->start(new Websocket($server, $logger, $acceptor, $relay), new DefaultErrorHandler);
        $this->info('Football WebSocket ready at ws://'.config('football.listen').' with '.$relay->count().' fixtures.');
        $relay->run();

        return self::SUCCESS;
    }
}

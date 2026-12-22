<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Http;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use NineRadius\Laravel\Config;
use NineRadius\Laravel\Events\EventMap;
use NineRadius\Laravel\Events\WebhookReceived;
use NineRadius\Webhook\CloudEvent;
use NineRadius\Webhook\WebhookReceiver;

/**
 * POST {webhook.path}. Verifies the signature on the raw body, drops
 * duplicates, then dispatches WebhookReceived and the typed event (e.g.
 * SessionStarted). 204 = done, 401 = bad signature, 400 = bad envelope,
 * 500 = a listener threw (9radius retries the delivery).
 */
final class WebhookController
{
    public function __invoke(Request $request, WebhookReceiver $receiver, Dispatcher $events, Container $app): Response
    {
        $map = EventMap::with(Config::of($app)->array('webhook.events'));
        $headers = [];
        foreach ($request->headers->all() as $k => $v) {
            $list = [];
            foreach ((array) $v as $x) {
                $list[] = (string) $x;
            }
            $headers[(string) $k] = $list;
        }
        $status = $receiver->handle($headers, (string) $request->getContent(), static function (CloudEvent $e) use ($events, $map): void {
            $events->dispatch(new WebhookReceived($e));
            $class = $map[$e->type] ?? null;
            if ($class !== null) {
                $events->dispatch(new $class($e));
            }
        });

        return new Response('', $status);
    }
}

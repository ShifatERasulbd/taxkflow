<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops a late request from logging the user back out right after they log in.
 *
 * Logging in destroys the old session and issues a new id. A request that left the browser
 * with the old cookie (another open tab polling, a request already in flight) is answered
 * afterwards, and Laravel revives the destroyed id as an empty guest session and sends it
 * back in Set-Cookie, overwriting the new login cookie. When the cookie names a session the
 * store no longer has, and nothing in the request issued a new id, we leave the browser's
 * cookies alone instead.
 */
class StartSession extends BaseStartSession
{
    /** Session id the request's cookie carried, if any. */
    protected ?string $incomingId = null;

    public function __construct(SessionManager $manager)
    {
        parent::__construct($manager, fn () => app(CacheFactory::class));
    }

    protected function startSession(Request $request, $session)
    {
        $id = $request->cookies->get($session->getName());
        $this->incomingId = is_string($id) && $id !== '' ? $id : null;

        return parent::startSession($request, $session);
    }

    protected function addCookieToResponse(Response $response, Session $session)
    {
        if ($this->revivedStaleSession($session)) {
            $config = $this->manager->getSessionConfig();
            // The CSRF cookie belongs to the revived session too, so keep the browser's current one.
            $response->headers->removeCookie('XSRF-TOKEN', $config['path'], $config['domain']);

            return;
        }

        parent::addCookieToResponse($response, $session);
    }

    /**
     * True when the session kept the cookie's id but the store had no live session under it.
     * Logged-in sessions are never revived ones, so they skip the extra store read.
     */
    protected function revivedStaleSession(Session $session): bool
    {
        if ($this->incomingId === null || $session->getId() !== $this->incomingId) {
            return false;
        }

        foreach (array_keys($session->all()) as $key) {
            if (Str::startsWith($key, 'login_')) {
                return false;
            }
        }

        // Runs before the session is saved, so this sees what the store held when the request
        // arrived. The handler returns '' for a missing or expired session.
        return $session->getHandler()->read($this->incomingId) === '';
    }
}

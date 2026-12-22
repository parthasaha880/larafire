<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

/**
 * XML external entities: DOCTYPEs that declare SYSTEM / PUBLIC or parameter entities, and
 * XInclude, in XML bodies (SOAP, XML-RPC, SAML, uploads sent as text) and in form fields.
 */
class Xxe extends AbstractFirewallMiddleware
{
    protected string $middleware = 'xxe';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->ruleConfig()['patterns'] ?? []));
    }

    protected function severity(): string
    {
        return 'high';
    }

    /**
     * @return list<string>
     */
    protected function inspectableValues(Request $request): array
    {
        $values = parent::inspectableValues($request);
        $body = (string) $request->getContent();

        if ($body !== '' && (str_contains($body, '<!') || str_contains($body, '<xi:'))) {
            $values[] = substr($body, 0, 65536);
        }

        return $values;
    }
}

<?php
namespace KaarBooking\Component\KaarBooking\Api\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\MVC\Controller\BaseController;
use KaarBooking\Component\KaarBooking\Administrator\Extension\Services;
abstract class BaseJsonController extends BaseController
{
    protected const API_VERSION = 'v1';

    protected function respond(mixed $data, int $status=200, array $meta=[]): never
    {
        $requestId = $this->requestId();
        $this->app->setHeader('Content-Type','application/json',true);
        $this->app->setHeader('Cache-Control','no-store',true);
        $this->app->setHeader('X-Content-Type-Options','nosniff',true);
        $this->app->setHeader('X-Kaar-API-Version',self::API_VERSION,true);
        $this->app->setHeader('X-Request-ID',$requestId,true);

        if (is_array($data) && isset($data['code'], $data['message']) && $status >= 400) {
            $data['error'] = [
                'status' => $status,
                'code' => (string) $data['code'],
                'detail' => (string) $data['message'],
            ];
        }

        if (is_array($data)) {
            $data['meta'] = array_merge(['apiVersion'=>self::API_VERSION,'requestId'=>$requestId], $data['meta'] ?? [], $meta);
        } else {
            $data = ['data'=>$data,'meta'=>array_merge(['apiVersion'=>self::API_VERSION,'requestId'=>$requestId],$meta)];
        }

        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        http_response_code($status);

        // close() ends the request before Joomla would send these itself.
        $this->app->sendHeaders();
        echo $body;
        $this->app->close();
    }

    protected function respondCollection(array $items, ?int $total=null): never
    {
        $limit=max(1,min(100,$this->input->getInt('limit',25)));
        $offset=max(0,$this->input->getInt('offset',0));
        $this->respond(['data'=>$items],200,['pagination'=>['limit'=>$limit,'offset'=>$offset,'count'=>count($items),'total'=>$total]]);
    }

    /** Accepts a Kaar access token. Joomla's API login is not involved, so the token works on Kaar routes only. */
    protected function requireAuthenticated(): void
    {
        $server = $this->input->server;
        $header = $server->getString('HTTP_AUTHORIZATION', '') ?: $server->getString('REDIRECT_HTTP_AUTHORIZATION', '');
        $user = $this->services()->apiSessions()->user($header);

        if (!$user) {
            $this->app->setHeader('WWW-Authenticate', 'Bearer', true);
            $this->respond(['code' => 'authentication_required', 'message' => 'Authentication required'], 401);
        }

        $this->app->loadIdentity($user);
    }

    /** @return array<string, mixed> */
    protected function jsonBody(): array
    {
        $data = json_decode(file_get_contents('php://input') ?: '{}', true, 32);

        if (!is_array($data)) {
            $this->respond(['code' => 'invalid_json', 'message' => 'The request body must be valid JSON.'], 400);
        }

        return $data;
    }

    protected function services(): Services
    {
        return $this->app->bootComponent('com_kaarbooking')->services();
    }

    protected function page(): array
    {
        return [max(1,min(100,$this->input->getInt('limit',25))),max(0,$this->input->getInt('offset',0))];
    }

    private function requestId(): string
    {
        $candidate=(string)$this->input->server->getString('HTTP_X_REQUEST_ID','');
        return preg_match('/^[A-Za-z0-9._:-]{8,80}$/',$candidate)===1?$candidate:bin2hex(random_bytes(12));
    }
}

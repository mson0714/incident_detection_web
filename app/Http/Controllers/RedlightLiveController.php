<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RedlightLiveController extends Controller
{
    private function worker(string $method, string $path, array $data = []): array
    {
        $client = Http::baseUrl(rtrim(config('redlight.url'), '/'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(2)->timeout(6);
        if (filled(config('redlight.token'))) {
            $client = $client->withToken(config('redlight.token'));
        }
        try {
            $r = $client->send($method, $path, [$method === 'GET' ? 'query' : 'json' => $data]);
        } catch (ConnectionException) {
            abort(503, 'Không kết nối được worker Red Light.');
        }
        if (! $r->successful()) {
            $detail = $r->json('detail');
            abort(in_array($r->status(), [404, 409, 422, 503]) ? $r->status() : 502,
                is_string($detail) ? $detail : 'Worker không chấp nhận yêu cầu live.');
        }
        return $r->json();
    }

    public function cameras()
    {
        return response()->json($this->worker('GET', '/live/cameras'));
    }

    public function open(Request $request)
    {
        $input = $request->validate(['camera' => 'required|string|alpha_dash:ascii|max:40']);
        $result = $this->worker('POST', '/live', $input);
        Cache::put('cctv-live:'.$result['id'], hash('sha256', $request->session()->getId()), now()->addMinutes(65));
        return response()->json($result, 201);
    }

    private function owned(Request $request, string $key): string
    {
        abort_unless(Cache::get('cctv-live:'.$key) === hash('sha256', $request->session()->getId()), 404);
        return '/live/'.$key;
    }

    public function frame(Request $request, string $key)
    {
        $path = $this->owned($request, $key);
        return response()->json($this->worker('GET', $path, [
            'after' => $request->integer('after', -1), 'seen' => $request->integer('seen', -1),
        ]))->header('Cache-Control', 'private, no-store');
    }

    public function arm(Request $request, string $key)
    {
        $path = $this->owned($request, $key);
        $data = $request->validate(['points' => 'required|array|list|size:5',
            'points.*' => 'required|array|list|size:2', 'points.*.*' => 'required|numeric|between:0,1']);
        return response()->json($this->worker('POST', $path.'/arm', $data));
    }

    public function stop(Request $request, string $key)
    {
        $result = $this->worker('DELETE', $this->owned($request, $key));
        Cache::forget('cctv-live:'.$key);
        return response()->json($result);
    }
}

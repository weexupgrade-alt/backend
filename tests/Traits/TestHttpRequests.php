<?php

namespace Tests\Traits;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Request as TestRequest;

trait TestHttpRequests
{
    use \Illuminate\Foundation\Testing\Concerns\MakesHttpRequests;

    protected TestRequest $request;
    protected TestResponse $response;

    /**
     * Visit the given URI with a GET request.
     *
     * @param  string  $uri
     * @param  array  $headers
     * @return TestResponse
     */
    public function get($uri, array $headers = []): TestResponse
    {
        $response = parent::get($uri, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a GET request, expecting a JSON response.
     *
     * @param  string  $uri
     * @param  array  $headers
     * @return TestResponse
     */
    public function getJson($uri, array $headers = []): TestResponse
    {
        $response = parent::getJson($uri, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a POST request.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function post($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::post($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a POST request, expecting a JSON response.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function postJson($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::postJson($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a PUT request.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function put($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::put($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a PUT request, expecting a JSON response.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function putJson($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::putJson($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a PATCH request.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function patch($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::patch($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a PATCH request, expecting a JSON response.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function patchJson($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::patchJson($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a DELETE request.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function delete($uri, array $data = [], array $headers = [])
    {
        $response = parent::delete($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with a DELETE request, expecting a JSON response.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function deleteJson($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::deleteJson($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with an OPTIONS request.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function options($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::options($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Visit the given URI with an OPTIONS request, expecting a JSON response.
     *
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function optionsJson($uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::optionsJson($uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Call the given URI with a JSON request.
     *
     * @param  string  $method
     * @param  string  $uri
     * @param  array  $data
     * @param  array  $headers
     * @return TestResponse
     */
    public function json($method, $uri, array $data = [], array $headers = []): TestResponse
    {
        $response = parent::json($method, $uri, $data, $headers);
        $this->response = $response;
        return $response;
    }

    /**
     * Call the given URI and return the Response.
     *
     * @param  string  $method
     * @param  string  $uri
     * @param  array  $parameters
     * @param  array  $cookies
     * @param  array  $files
     * @param  array  $server
     * @param  string|null  $content
     * @return TestResponse
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null): \Illuminate\Testing\TestResponse
    {
        $kernel = $this->app->make(HttpKernel::class);

        $files = array_merge($files, $this->extractFilesFromDataArray($parameters));

        $symfonyRequest = SymfonyRequest::create(
            $this->prepareUrlForRequest($uri),
            $method,
            $parameters,
            $cookies,
            $files,
            array_replace($this->serverVariables, $server),
            $content
        );
        $this->request =  $symfonyRequest;

        $response = $kernel->handle(
            $request = Request::createFromBase($symfonyRequest)
        );

        $kernel->terminate($request, $response);

        if ($this->followRedirects) {
            $response = $this->followRedirects($response);
        }

        return $this->createTestResponse($response);
    }
}

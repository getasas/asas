<?php

namespace Tests\Unit;

use App\Http\Requests\ApiMasterRequest;
use Modules\Media\Http\Requests\Media\MediaUploadRequest;
use Tests\TestCase;

class MediaUploadRequestTest extends TestCase
{
    public function test_media_upload_request_uses_the_api_request_base(): void
    {
        $request = new MediaUploadRequest;

        $this->assertInstanceOf(ApiMasterRequest::class, $request);
        $this->assertArrayHasKey('file', $request->rules());
        $this->assertArrayHasKey('collection', $request->rules());
    }
}

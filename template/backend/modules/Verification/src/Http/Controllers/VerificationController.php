<?php

namespace Modules\Verification\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Verification\Http\Requests\VerificationRequest;
use Modules\Verification\Services\VerificationService;
use Random\RandomException;

class VerificationController
{
    public function __construct(protected VerificationService $service) {}

    public function send(VerificationRequest $request): JsonResponse
    {
        try {
            $this->service->send(
                $request->input('type'),
                $request->input('target'),
                $request->input('token')
            );

            return json(__('Verification code sent successfully.'));
        } catch (RandomException $e) {
            log_activity('error', [
                'message' => 'VerificationFacade send failed',
                'error'   => $e->getMessage(),
                'target'  => $request->input('target'),
                'type'    => $request->input('type'),
            ]);

            return json(__('The target is invalid.'), status: 'fail', headerStatus: 422);
        } catch (Exception $e) {
            log_activity('error', [
                'message' => 'VerificationFacade send failed',
                'error'   => $e->getMessage(),
                'target'  => $request->input('target'),
                'type'    => $request->input('type'),
            ]);

            return json(__('Error happened while trying to send verification code, please try again later !'), status: 'fail', headerStatus: 422);
        }
    }

    /**
     * @throws Exception
     */
    public function verify(VerificationRequest $request): JsonResponse
    {
        try {
            $success = $this->service->verify(
                $request->input('type'),
                $request->input('target'),
                $request->input('code'),
                $request->input('token')
            );

            return response()->json(['success' => $success]);
        } catch (RandomException $e) {
            log_activity('error', [
                'message' => 'VerificationFacade failed',
                'error'   => $e->getMessage(),
                'target'  => $request->input('target'),
                'type'    => $request->input('type'),
            ]);

            return json(__('The target is invalid.'), status: 'fail', headerStatus: 422);
        } catch (Exception $e) {
            log_activity('error', [
                'message' => 'VerificationFacade failed',
                'error'   => $e->getMessage(),
                'target'  => $request->input('target'),
                'type'    => $request->input('type'),
            ]);

            return json(__('Error happened while trying to verify the code, please try again later !'), status: 'fail', headerStatus: 422);
        }
    }

    /**
     * @throws ValidationException
     */
    public function resend(VerificationRequest $request): JsonResponse
    {
        return $this->send($request);
    }
}

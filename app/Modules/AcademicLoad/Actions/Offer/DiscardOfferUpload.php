<?php

namespace App\Modules\AcademicLoad\Actions\Offer;

use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Descarta una subida de la oferta que estaba por aplicar y borra sus renglones, que traen RFC. La oferta no cambia.
 */
final class DiscardOfferUpload
{
    /**
     * @throws ValidationException
     */
    public function handle(OfferUpload $upload, User $actor): void
    {
        DB::transaction(function () use ($upload, $actor): void {
            $locked = OfferUpload::query()->lockForUpdate()->findOrFail($upload->id);

            if ($locked->status !== OfferUploadStatus::Reviewed) {
                throw ValidationException::withMessages(['upload' => 'Esta subida ya no está por aplicar.']);
            }

            $locked->update(['status' => OfferUploadStatus::Discarded]);
            DB::table('offer_upload_sessions')->where('offer_upload_id', $locked->id)->delete();
            DB::table('offer_upload_groups')->where('offer_upload_id', $locked->id)->delete();

            activity()->performedOn($locked)->causedBy($actor)->event('offer_upload_discarded')->log('Descartó una subida de la oferta académica del SII');
        });

        $upload->refresh();
    }
}

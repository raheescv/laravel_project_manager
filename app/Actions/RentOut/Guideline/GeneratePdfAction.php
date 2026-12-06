<?php

namespace App\Actions\RentOut\Guideline;

use App\Enums\RentOut\HandoverGuideline;
use App\Models\RentOut;
use App\Services\CompanyLogoResolver;
use App\Support\RentOutHandoverGuidelines;
use App\Traits\UsesBrowsershot;

/**
 * Render a hand-over guideline document (Building Rules, Key Handover Form) for
 * one booking as an A4 PDF. A read-only Generate* action: returns the PDF bytes
 * and lets a rendering failure throw.
 *
 * Chrome, never dompdf: the document is bilingual and dompdf prints Arabic
 * unshaped. The header and footer artwork from Settings repeat on every page as
 * Chrome's page header/footer, which is also where the page number and the
 * owner's initials (their signature, once signed) are printed.
 */
class GeneratePdfAction
{
    use UsesBrowsershot;

    private const SIDE_MARGIN_MM = 14;

    public function execute(int $rentOutId, HandoverGuideline $document): string
    {
        $rentOut = RentOut::with(['account', 'property', 'building', 'group', 'type', 'guidelineSignatures'])->findOrFail($rentOutId);

        $print = RentOutHandoverGuidelines::forPrint($rentOut, $document);
        $content = $print['content'];
        $signatureSrcs = array_map(fn ($signature) => RentOutHandoverGuidelines::imageDataUri($signature?->signature_path), $print['signatures']);

        if ($document->isKeyForm()) {
            return $this->keyFormPdf($print, $signatureSrcs);
        }

        $headerImage = RentOutHandoverGuidelines::imageDataUri($content['header_image']);
        $footerImage = RentOutHandoverGuidelines::imageDataUri($content['footer_image']);
        $headerMm = $headerImage ? RentOutHandoverGuidelines::imageHeightMm($content['header_image']) : null;
        $footerMm = $footerImage ? RentOutHandoverGuidelines::imageHeightMm($content['footer_image']) : null;
        $initials = RentOutHandoverGuidelines::imageDataUri($print['signature']?->signature_path);

        $html = view('print.rentout.guideline', [
            ...$print,
            'interactive' => false,
            'headerImage' => null,
            'footerImage' => null,
            'hasPageHeader' => (bool) $headerImage,
            'companyLogo' => CompanyLogoResolver::dataUri(),
            'signatureSrc' => $initials,
            'signatureSrcs' => $signatureSrcs,
        ])->render();

        return $this->makeBrowsershot($html)
            ->format('A4')
            ->margins(
                $headerMm ? $headerMm + 4 : 12,
                self::SIDE_MARGIN_MM,
                $footerMm ? $footerMm + 2 : 18,
                self::SIDE_MARGIN_MM
            )
            ->showBackground()
            ->showBrowserHeaderAndFooter()
            ->headerHtml($headerImage ? $this->imageBand($headerImage) : '<div></div>')
            ->footerHtml($this->footerHtml($footerImage, $initials))
            ->pdf();
    }

    /**
     * The Key Handover Form has its own header/footer artwork, repeated on every
     * page like the booklet's, with the owner's signature as the initials in the
     * footer. Without artwork it prints its gold letterhead band in the page and
     * the footnote (company | record) with the page number at the foot.
     *
     * @param  array<string, mixed>  $print
     * @param  array<string, ?string>  $signatureSrcs
     */
    private function keyFormPdf(array $print, array $signatureSrcs): string
    {
        $content = $print['content'];
        $headerImage = RentOutHandoverGuidelines::imageDataUri($content['header_image']);
        $footerImage = RentOutHandoverGuidelines::imageDataUri($content['footer_image']);
        $headerMm = $headerImage ? RentOutHandoverGuidelines::imageHeightMm($content['header_image']) : null;
        $footerMm = $footerImage ? RentOutHandoverGuidelines::imageHeightMm($content['footer_image']) : null;
        $ownerSignature = $signatureSrcs['owner'] ?? null;

        $html = view('print.rentout.guideline', [
            ...$print,
            'interactive' => false,
            'headerImage' => null,
            'footerImage' => null,
            'hasPageHeader' => true,
            'companyLogo' => CompanyLogoResolver::dataUri(),
            'signatureSrc' => $ownerSignature,
            'signatureSrcs' => $signatureSrcs,
        ])->render();

        return $this->makeBrowsershot($html)
            ->format('A4')
            ->margins($headerMm ? $headerMm + 4 : 12, self::SIDE_MARGIN_MM, $footerMm ? $footerMm + 2 : 18, self::SIDE_MARGIN_MM)
            ->showBackground()
            ->showBrowserHeaderAndFooter()
            ->headerHtml($headerImage ? $this->imageBand($headerImage) : '<div></div>')
            ->footerHtml($footerImage ? $this->footerHtml($footerImage, $ownerSignature) : $this->footnoteFooter($content))
            ->pdf();
    }

    /** @param  array<string, mixed>  $content */
    private function footnoteFooter(array $content): string
    {
        return '<div style="width:100%;box-sizing:border-box;padding:0 '.self::SIDE_MARGIN_MM.'mm;-webkit-print-color-adjust:exact;">'
            .'<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding-top:4px;border-top:1px solid #7a6a2f;'
            .'font-family:Arial,sans-serif;font-size:8px;color:#555;">'
            .'<span>'.e($content['footnote_en']).'</span>'
            .'<span><span class="pageNumber"></span> / <span class="totalPages"></span></span>'
            .'<span dir="rtl">'.e($content['footnote_ar']).'</span>'
            .'</div></div>';
    }

    /** Chrome renders header/footer templates on their own, so everything is inline. */
    private function imageBand(string $src): string
    {
        return '<div style="width:100%;margin:0;padding:0;-webkit-print-color-adjust:exact;">'
            .'<img src="'.$src.'" style="display:block;width:100%;height:auto;"></div>';
    }

    /**
     * The footer artwork carries the ruled line, the location ribbon and the
     * "Owner initials" caption; the page number sits under the line on the right
     * and the owner's signature beside the caption. Without artwork the same
     * three are drawn in plain type.
     */
    private function footerHtml(?string $footerImage, ?string $initials): string
    {
        $pageNo = '<span class="pageNumber"></span> / <span class="totalPages"></span>';

        if ($footerImage) {
            $sign = $initials
                ? '<img src="'.$initials.'" style="position:absolute;left:31%;top:42%;height:40%;">'
                : '';

            return '<div style="position:relative;width:100%;margin:0;padding:0;-webkit-print-color-adjust:exact;">'
                .'<img src="'.$footerImage.'" style="display:block;width:100%;height:auto;">'
                .$sign
                .'<div style="position:absolute;right:6%;top:46%;font-family:Arial,sans-serif;font-size:8px;color:#7a6a3a;">'.$pageNo.'</div>'
                .'</div>';
        }

        $sign = $initials ? '<img src="'.$initials.'" style="height:22px;vertical-align:middle;margin-left:6px;">' : '';

        return '<div style="width:100%;box-sizing:border-box;padding:0 '.self::SIDE_MARGIN_MM.'mm;-webkit-print-color-adjust:exact;">'
            .'<div style="display:flex;justify-content:space-between;align-items:center;padding-top:4px;border-top:1px solid #a08a52;'
            .'font-family:Arial,sans-serif;font-size:8px;color:#333;">'
            .'<span>Owner initials &bull; <span dir="rtl">توقيع مختصر</span>'.$sign.'</span>'
            .'<span>'.$pageNo.'</span>'
            .'</div></div>';
    }
}

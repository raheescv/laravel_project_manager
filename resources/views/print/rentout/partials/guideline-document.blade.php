{{-- One hand-over guideline document for one booking — the same markup for the
     PDF and the on-screen sign page. Building Rules is a booklet; Owner Guidelines
     is the Key Handover Form (HandoverGuideline::layout()).

     Expects, from RentOutHandoverGuidelines::forPrint():
       $document, $content, $cover, $sections, $signature (the owner's), $signatures (by role)
     plus:
       $headerImage / $footerImage  artwork drawn inline (the sign page); the PDF
                                    repeats it on every page instead and passes null
       $hasPageHeader               true when the PDF page header carries the artwork
       $companyLogo                 used by the plain title block when there is no artwork
       $signatureSrc                the owner's saved signature, or null
       $signatureSrcs               every saved signature by role (the key form)
       $interactive                 true on the sign page — the signature box is a pad
       $rentOut                     needed when $interactive --}}
@if ($document->isKeyForm())
    @include('print.rentout.partials.guideline-key-form')
@else
    @include('print.rentout.partials.guideline-booklet')
@endif

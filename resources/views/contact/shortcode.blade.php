{{-- [contact-form id="..."]: a form from Contact > Forms, in an article or a page-builder layout. --}}
<section class="not-prose site-card my-8 p-5 text-left text-navy sm:p-8" aria-label="{{ $form->name }}">
    @include('contact.form', ['form' => $form])
</section>

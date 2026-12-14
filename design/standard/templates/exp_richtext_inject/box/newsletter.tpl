{* exp_richtext_inject: newsletter sign-up box. Variables: $index, $preset, $name, $node (may be empty).
   The link target is exp_richtext_inject.ini [BoxSettings] NewsletterUrl. *}
<p class="exp-inject__title">{'Get new articles by email'|i18n( 'extension/exp_richtext_inject' )}</p>
<p class="exp-inject__text">{'One short email when something new is published. No tracking, unsubscribe with one click.'|i18n( 'extension/exp_richtext_inject' )}</p>
<p class="exp-inject__action"><a class="exp-inject__button" href={ezini( 'BoxSettings', 'NewsletterUrl', 'exp_richtext_inject.ini' )|ezurl}>{'Subscribe'|i18n( 'extension/exp_richtext_inject' )}</a></p>

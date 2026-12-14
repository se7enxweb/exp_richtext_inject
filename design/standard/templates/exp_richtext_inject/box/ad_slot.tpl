{* exp_richtext_inject: an empty ad slot for the ad script of the site to fill. $index numbers the slots of one
   article (1, 2, 3); the identifier prefix is exp_richtext_inject.ini [BoxSettings] AdSlotPrefix. *}
<span class="exp-inject__label">{'Advertisement'|i18n( 'extension/exp_richtext_inject' )}</span>
<div class="exp-inject__slot" id="{concat( ezini( 'BoxSettings', 'AdSlotPrefix', 'exp_richtext_inject.ini' ), '-', $index )|wash}" data-ad-slot="{concat( ezini( 'BoxSettings', 'AdSlotPrefix', 'exp_richtext_inject.ini' ), '-', $index )|wash}"></div>

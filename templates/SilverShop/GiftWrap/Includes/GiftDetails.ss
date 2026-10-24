<%-- Theme-overridable gift block, rendered with an Order in scope (confirmation page, receipt email, account
     order view, and -- once shipping-labels exposes a slip hook -- the packing slip as a gift receipt). This
     module ships a functional, unstyled fallback; the storefront module provides the styled version. --%>
<% if $HasGiftDetails %>
<div class="gift-details">
    <h3 class="gift-details__heading"><%t SilverShop\GiftWrap\Extension\GiftOrderExtension.GiftHeader 'Gift' %></h3>
    <% if $IsGiftWrapped %>
        <p class="gift-details__wrap">
            <%t SilverShop\GiftWrap\Extension\GiftOrderExtension.GiftWrap 'Gift wrapping' %>: $GiftWrapOption.Title
        </p>
    <% end_if %>
    <% if $GiftTo %>
        <p class="gift-details__to"><%t SilverShop\GiftWrap\Extension\GiftOrderExtension.GiftTo 'To' %>: $GiftTo</p>
    <% end_if %>
    <% if $GiftFrom %>
        <p class="gift-details__from"><%t SilverShop\GiftWrap\Extension\GiftOrderExtension.GiftFrom 'From' %>: $GiftFrom</p>
    <% end_if %>
    <% if $GiftMessage %>
        <div class="gift-details__message">$NiceGiftMessage</div>
    <% end_if %>
</div>
<% end_if %>

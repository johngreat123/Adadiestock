// Applies the shop's look & layout before the first paint (light mode only).
(function () {
  try {
    localStorage.removeItem('shopstock-theme')
    var l = JSON.parse(localStorage.getItem('shopstock-layout') || '{}')
    var d = document.documentElement.dataset
    if (l.corners) d.corners = l.corners
    if (l.card_style) d.card = l.card_style
    if (l.font) d.font = l.font
    if (l.text_size) d.text = l.text_size
    if (l.product_view) d.view = l.product_view
  } catch (e) { /* storage blocked: defaults */ }
})()

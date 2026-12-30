// Dibuja cada código QR en el navegador: el documento nunca sale a un servicio externo.
document.querySelectorAll('[data-qr]').forEach((contenedor) => {
    const codigo = qrcode(0, 'M');
    codigo.addData(contenedor.dataset.qr);
    codigo.make();
    contenedor.innerHTML = codigo.createSvgTag({ cellSize: 4, margin: 16, scalable: true });
});

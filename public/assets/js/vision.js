// What a picture looks like, as 1,280 small numbers: pictures of the same kind of thing get numbers that are alike.
// It works on the device, so a picture that is only used to search never leaves it. The model is MobileNet V2 (Apache 2.0),
// in lib/vision, about 5.5 MB; it is fetched the first time it is needed and then kept by the browser.
(function () {
  const from = document.currentScript.src, SIDE = 224, END = 'module_apply_default/MobilenetV2/Logits/AvgPool';
  let ready;
  function start() {
    return ready ||= (async () => {
      if (!window.tf) await new Promise((done, failed) => { const script = Object.assign(document.createElement('script'), { src: new URL('../../lib/vision/tf.js', from).href, onload: done, onerror: failed }); document.head.append(script); });
      const best = await tf.setBackend('webgl').catch(() => false); if (!best) await tf.setBackend('cpu');   // slower, but works everywhere
      await tf.ready(); return tf.loadGraphModel(new URL('../../lib/vision/model.json', from).href);
    })().catch(e => { ready = null; throw e; });
  }
  // The middle of the picture, all of it and closer up, as what is on the photo is mostly in the middle
  function middle(canvas, share) {
    const side = Math.min(canvas.width, canvas.height) * share, small = document.createElement('canvas'); small.width = small.height = SIDE;
    small.getContext('2d').drawImage(canvas, (canvas.width - side) / 2, (canvas.height - side) / 2, side, side, 0, 0, SIDE, SIDE); return small;
  }
  window.photoMarks = async function (canvas) {
    const model = await start();
    const answer = tf.tidy(() => {
      const views = tf.stack([1, .65].map(share => tf.div(tf.cast(tf.browser.fromPixels(middle(canvas, share)), 'float32'), 255)));
      return tf.sqrt(tf.mean(tf.reshape(model.execute(views, END), [2, -1]), 0));
    });
    const numbers = await answer.data(); answer.dispose();
    const most = Math.max(...numbers); if (!(most > 0)) throw new Error('That picture can\'t be read.');
    return new Blob([Uint8Array.from(numbers, n => Math.round(n / most * 255))], { type: 'application/octet-stream' });
  };
})();

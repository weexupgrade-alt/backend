const PDFDocument = require('pdfkit');
const fs = require('fs');
const process = require('process');
const _ = require('lodash');

const args = process.argv.slice(2);
const fileSavePath = _.last(args);
const images = args.slice(0, args.length - 1);

let doc = new PDFDocument({size: [288, 432], autoFirstPage: false});
doc.pipe(fs.createWriteStream(fileSavePath));

_.each(images, function(image) {
    doc.addPage().image(image, 0, 0, { width: 288 });
});

doc.end();

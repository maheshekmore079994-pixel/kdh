import assert from 'node:assert/strict';
import { cropBox, placement } from './scan-print-layout.js';
assert.deepEqual(cropBox(100, 200, [10, 20, 30, 40]), {left:40,bottom:60,right:80,top:180});
assert.throws(() => cropBox(100,100,[80,0,10,0]));
for (const rotation of [0,90,180,270,-90]) for (const landscape of [false,true]) {
    const p = placement(300,500,rotation,landscape);
    const a = p.angle * Math.PI/180;
    for (const [x,y] of [[0,0],[p.width,0],[0,p.height],[p.width,p.height]]) {
        const tx=p.x+x*Math.cos(a)-y*Math.sin(a), ty=p.y+x*Math.sin(a)+y*Math.cos(a);
        assert.ok(tx >= 22.6 && ty >= 22.6 && tx <= p.pageWidth-22.6 && ty <= p.pageHeight-22.6);
    }
}
console.log('Scan & Print layout tests passed');

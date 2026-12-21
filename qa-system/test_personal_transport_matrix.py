"""Development-only matrix tests; injected transports never ship in installers."""
import subprocess
import unittest
from pathlib import Path

MATRIX = str(Path(__file__).with_name('personal_transport_matrix.js').resolve())

class MatrixTests(unittest.TestCase):
    def test_matrix_and_safe_records(self):
        js = r'''
const a=require('node:assert/strict'), m=require(process.argv[1]);
(async()=>{
 const site='https://rointansupplement.ir/wsm-connect', secret='unit-test-private'; let calls=[];
 const ok=async (url,init)=>{ calls.push({url,init}); a.equal(init.method,'GET');a.equal(init.credentials,'omit');a.equal(init.body,undefined);return new Response(JSON.stringify({namespace:'wsm/v1',routes:{}}),{status:200}) };
 const fail=async()=>{throw Error(secret)};
 const w=await m.measurePublic(site,'webview',ok), n=await m.measurePublic(site,'native',ok), f=await m.measurePublic(site,'native',fail);
 a.equal(w.success,true);a.equal(n.success,true);a.equal(f.success,false);a.equal(calls.length,2);
 a.equal(m.selectTransport(w,n),'native');a.equal(m.selectTransport(w,f),'webview');a.equal(m.selectTransport(f,n),'native');a.equal(m.selectTransport(f,f),null);
 a.equal(m.classify(w,n),'PUBLIC_CONNECTIVITY_OK');a.equal(m.classify(w,f),'NATIVE_PUBLIC_FAILURE');a.equal(m.classify(f,n),'WEBVIEW_PUBLIC_FAILURE');
 a.equal(m.classify(f,f,{dns:'fail'}),'DNS_OR_NETWORK_POLICY_FAILURE');a.equal(m.classify(f,f,{dns:'pass',tcp:'fail'}),'TCP_443_FAILURE');a.equal(m.classify(f,f,{dns:'pass',tcp:'pass',tls:'fail'}),'TLS_HANDSHAKE_FAILURE');
 a.equal(m.classify(f,f),'PUBLIC_CONNECTIVITY_FAILURE_UNDETERMINED');a.equal(m.classify(w,n,null,{attempted:true,success:false}),'HANDSHAKE_FAILURE');
 a(!JSON.stringify([w,n,f]).includes(secret));a.equal(f.category,'NATIVE_TRANSPORT_FAILURE');
})().catch(e=>{console.error(e);process.exit(1)});
'''
        result = subprocess.run(['node','-e',js,MATRIX],capture_output=True,text=True,timeout=30)
        self.assertEqual(result.returncode,0,result.stderr)

if __name__ == '__main__': unittest.main()

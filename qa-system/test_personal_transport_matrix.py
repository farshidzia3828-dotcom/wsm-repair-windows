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
 a.equal(w.request_started,'unknown');a.equal(w.response_received,true);
 const denied=await m.measurePublic(site,'native',async()=>new Response(null,{status:403}));
 a.equal(denied.http_status,403);a.equal(denied.category,'HTTP_ERROR');a.equal(denied.response_received,true);
 const bodyfail=await m.measurePublic(site,'native',async()=>({ok:true,status:200,json:async()=>{throw 'invalid args '+secret}}));
 a.equal(bodyfail.response_received,true);a.equal(bodyfail.safe_error_code,'IPC_INVALID_ARGS');a(!JSON.stringify(bodyfail).includes(secret));
 a.equal(m.selectTransport(w,n),'native');a.equal(m.selectTransport(w,f),'webview');a.equal(m.selectTransport(f,n),'native');a.equal(m.selectTransport(f,f),null);
 a.equal(m.classify(w,n),'PUBLIC_CONNECTIVITY_OK');a.equal(m.classify(w,f),'NATIVE_PUBLIC_FAILURE');a.equal(m.classify(f,n),'WEBVIEW_PUBLIC_FAILURE');
 a.equal(m.classify(f,f,{dns:'fail'}),'DNS_OR_NETWORK_POLICY_FAILURE');a.equal(m.classify(f,f,{dns:'pass',tcp:'fail'}),'TCP_443_FAILURE');a.equal(m.classify(f,f,{dns:'pass',tcp:'pass',tls:'fail'}),'TLS_HANDSHAKE_FAILURE');
 a.equal(m.classify(f,f),'PUBLIC_CONNECTIVITY_FAILURE_UNDETERMINED');a.equal(m.classify(w,n,null,{attempted:true,success:false}),'HANDSHAKE_FAILURE');
 a(!JSON.stringify([w,n,f]).includes(secret));a.equal(f.category,'NATIVE_TRANSPORT_FAILURE');
 for(const [message,code] of [
   ['missing client-config header','IPC_MISSING_CLIENT_CONFIG'],
   ['invalid args `clientConfig`: '+secret,'IPC_INVALID_ARGS'],
   ['Command plugin:http|fetch not allowed by ACL '+secret,'PERMISSION_OR_SCOPE_DENIED'],
   ['command fetch not found '+secret,'IPC_COMMAND_NOT_FOUND'],
   ['plugin http not initialized '+secret,'PLUGIN_UNAVAILABLE'],
   ['error sending request for url (https://private.invalid/?key='+secret+')','TRANSPORT_SEND_FAILURE'],
   ['dns '+secret,'DNS_MENTIONED'],['tls '+secret,'TLS_MENTIONED'],['certificate '+secret,'CERTIFICATE_MENTIONED']]) {
   const r=await m.measurePublic(site,'native',async()=>{throw message});
   a.equal(r.safe_error_code,code);a.equal(r.request_started,'unknown');a.equal(r.response_received,false);
   a(!JSON.stringify(r).includes(secret));a(!JSON.stringify(r).includes('private.invalid'));
 }
 const te=await m.measurePublic(site,'webview',async()=>{throw new TypeError('Failed to fetch '+secret)});
 a.equal(te.safe_error_code,'FETCH_FAILED');a.equal(te.error_name,'TypeError');a(!JSON.stringify(te).includes(secret));
})().catch(e=>{console.error(e);process.exit(1)});
'''
        result = subprocess.run(['node','-e',js,MATRIX],capture_output=True,text=True,timeout=30)
        self.assertEqual(result.returncode,0,result.stderr)

if __name__ == '__main__': unittest.main()

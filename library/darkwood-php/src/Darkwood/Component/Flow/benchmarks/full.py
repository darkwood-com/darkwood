"""Run from Flow root. Writes NDJSON to stdout. Only binds loopback."""
import json, os, subprocess, threading, time
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
class Handler(BaseHTTPRequestHandler):
    def log_message(self,*args): pass
    def do_GET(self):
        start=time.perf_counter_ns()
        time.sleep(.005)
        self.send_response(200)
        self.end_headers()
        samples.append((self.path,start,time.perf_counter_ns()))
        self.wfile.write(self.path.encode())
samples=[]
with ThreadingHTTPServer(('127.0.0.1',0),Handler) as server:
    threading.Thread(target=server.serve_forever,daemon=True).start()
    for rep in range(5):
        for args in [['run.php'],['run.php','--burst'],['io.php'],['process.php']]:
            samples.clear()
            lines=subprocess.check_output(['php','benchmarks/'+args[0],*args[1:]],env=dict(os.environ,PORT=str(server.server_port))).splitlines()
            offset=0
            for line in lines:
                row=json.loads(line)
                if row.get('mode') in ('blocking','cooperative','mixed'):
                    group=samples[offset:offset+24]
                    assert len(group)==24
                    offset+=24
                    row['server']=group
                    row['overlap']=max(sum(a<=t<b for _,a,b in group) for _,t,_ in group)
                print(json.dumps(dict(rep=rep,**row)),flush=True)
    server.shutdown()

"""Loopback HTTP/2 framing for the PHP unary handler, using its JSON codec."""
import base64
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import subprocess
import time

import grpc


def unary(payload, context):
    headers = {}
    for name, value in context.invocation_metadata():
        if name in ('authorization', 'x-tenant'):
            if name in headers:
                context.abort(grpc.StatusCode.INVALID_ARGUMENT, 'Duplicate metadata')
            headers[name] = value
    remaining = context.time_remaining()
    envelope = dict(payload=base64.b64encode(payload).decode(), headers=headers)
    if remaining is not None and remaining < 60:
        envelope['deadline'] = time.time() + remaining
    try:
        result = subprocess.run(['php', str(Path(__file__).with_name('unary.php'))],
                                input=json.dumps(envelope).encode(), stdout=subprocess.PIPE,
                                check=True, timeout=min(5, remaining) if remaining is not None else 5)
        reply = json.loads(result.stdout)
    except subprocess.TimeoutExpired:
        context.abort(grpc.StatusCode.DEADLINE_EXCEEDED, 'Deadline exceeded')
    except (subprocess.CalledProcessError, ValueError):
        context.abort(grpc.StatusCode.INTERNAL, 'Transport failure')
    if reply['status']:
        code = next(code for code in grpc.StatusCode if code.value[0] == reply['status'])
        context.abort(code, code.name)
    return reply['message'].encode()


def start():
    server = grpc.server(ThreadPoolExecutor(max_workers=2))
    server.add_generic_rpc_handlers((grpc.method_handlers_generic_handler(
        'orders.Quotes', {'Quote': grpc.unary_unary_rpc_method_handler(unary)}),))
    port = server.add_insecure_port('127.0.0.1:0')
    server.start()
    return server, port


if __name__ == '__main__':
    server, port = start()
    print(port, flush=True)
    server.wait_for_termination()

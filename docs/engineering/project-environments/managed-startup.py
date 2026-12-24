"""Trace managed consumer startup; the adjacent README pins the implementation."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Managed startup and relay identity | Existing implementation\nDotted arrows show ordered runtime steps',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'labelloc': 't', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.5', 'margin': '0.15,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    select = Node('Agent OS · ProjectEnvironment::run\nSelect checkout and Compose project', nodeid='select')
    prepare = Node('Agent OS · ProjectCompose::run\nClear old records for this checkout\nLook up binding and create empty opt-in mounts\nUse primary or app-SLUG for each directory', nodeid='prepare')
    ready = Node('Consumer hooks + Docker Compose\nRun optional startup, select routes and withdraw obsolete pairs\nRun Compose up --wait and optional readiness without a record', nodeid='ready')
    unbound = Node('Agent OS · ProjectEnvironment::run\nReport no preview URLs', nodeid='unbound')
    route = Node('Agent OS · IngressPreview::start\nRecheck binding and select site, apps and granted tools\nSupplier checks readiness and certificate for each route', nodeid='route')
    relay = Node('Agent OS · IngressPreview::deploy\nStop old gateway and recreate relay\nInspect its private-bridge IP and instance DNS name', nodeid='relay')
    gateway = Node('Agent OS · IngressPreview::deploy\nPublish readable relay.json, then start gateway', nodeid='gateway')
    no_identity = Node('Agent OS · IngressPreview::deploy\nStart relay and gateway without a record', nodeid='no_identity')
    verify = Node('Agent OS · Ingress::live\nVerify HTTPS for the selected host', nodeid='verify')
    failed = Node('Agent OS · IngressPreview::start\nRemove attempted route record, if enabled\nRethrow failure', nodeid='failed')
    result = Node('Agent OS · ProjectEnvironment::run\nReport completed steps and verified URLs', nodeid='result')

    select >> Edge(label='1. Enter managed startup') >> prepare
    prepare >> Edge(label='2. Prepare and start selected backend') >> ready
    ready >> Edge(label='3a. If bound, begin preview') >> route
    ready >> Edge(label='3b. If unbound') >> unbound
    route >> Edge(label='4a. Opted-in site or app') >> relay
    relay >> Edge(label='5. Use observed relay endpoint') >> gateway
    route >> Edge(label='4b. Opted-out app, site or tool') >> no_identity
    gateway >> Edge(label='6. Gateway started') >> verify
    no_identity >> Edge(label='6. Gateway started') >> verify
    verify >> Edge(label='7a. All selected routes verified') >> result
    route >> Edge(label='7b. Supplier, deployment\nor HTTPS check fails') >> failed

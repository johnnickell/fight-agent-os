"""Render the native Build repair-accounting flow."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

SOURCE = 'a529d33cc443212e0639f7756b148ac7a9d46cda'

with Diagram(
    'How Build charges and corrects repairs\nExisting implementation · ' + SOURCE,
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '17', 'pad': '0.25', 'ranksep': '0.65',
                'labelloc': 't', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '12', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'width': '2.45', 'height': '0.50', 'margin': '0.15', 'labelloc': 'c'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '10'},
):
    stage = Node('Build coordinator\nEngineer request and proposed count', nodeid='stage')
    report = Node('Independent Review or QA\nBound report with confirmed findings', nodeid='report')
    admission = Node('Dispatch preflight · history.mjs\nCheck exclusive scope and candidate evidence', nodeid='admission')
    correction = Node('Original Build session\n/fight-repair-correct', nodeid='correction')
    history = Node('Original Pi history\nStage attempts, approvals and corrections', nodeid='history')
    count = Node('buildRepairCount · history.mjs\nCompute usage and approved total', nodeid='count')
    readers = Node('Dispatch checks, status, resume and Sync\nUse the same count', nodeid='readers')
    stage >> Edge(label='D1. Submit bounded assignment', style='dotted') >> admission
    report >> Edge(label='D2. Check visible finding declarations\nIgnore commented, quoted and fenced examples', style='dotted') >> admission
    admission >> Edge(label='D3. Record dispatch before worker binding\nReserve once for a repair; record the outcome\nVerified no-start keeps the reservation', style='dotted') >> history
    correction >> Edge(label='C1. Require recognized ordinary scope\nand a matching original receipt', style='dotted') >> history
    history >> Edge(label='R1. Read settled attempts and count changes', style='dotted') >> count
    count >> Edge(label='R2. Apply the projected count', style='dotted') >> readers
    Node('Legend: dotted arrow = runtime interaction or data flow.', nodeid='legend', shape='note')

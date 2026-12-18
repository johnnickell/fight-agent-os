"""Render the native Build repair-accounting flow."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

SOURCE = '73d076770fb1b1b829ee44991e9852d74a5236c9'

with Diagram(
    'How Build charges and corrects repairs\nImplementation · ' + SOURCE,
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '17', 'pad': '0.25', 'ranksep': '0.65',
                'labelloc': 't', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '12', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'width': '2.45', 'height': '0.50', 'margin': '0.15', 'labelloc': 'c'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '10'},
):
    stage = Node('Build coordinator\nEngineer request and proposed count', nodeid='stage')
    report = Node('Independent Review or QA\nConfirmed IDs in the report header', nodeid='report')
    admission = Node('Dispatch preflight · history.mjs\nCheck exclusive scope and candidate evidence', nodeid='admission')
    correction = Node('Original Build session\n/fight-repair-correct', nodeid='correction')
    history = Node('Original Pi history\nStage attempts, approvals and corrections', nodeid='history')
    count = Node('buildRepairCount · history.mjs\nCompute usage and approved total', nodeid='count')
    saved = Node('Status and Sync\nRead the saved count', nodeid='saved')
    stage_limit = Node('Dispatch checks and resume\nUse the previous limit for a held retry\nor Review-only recovery', nodeid='stage_limit')
    stage >> Edge(label='D1. Submit bounded assignment', style='dotted') >> admission
    report >> Edge(label='D2. Verify receipt, report, commit and snapshot\nRead only the opening list\nCurrent findings can reconfirm an exact retry', style='dotted') >> admission
    admission >> Edge(label='D3. Record dispatch before worker binding\nReserve once for a repair; record the outcome\nVerified no-start keeps the reservation', style='dotted') >> history
    correction >> Edge(label='C1. Verify ordinary scope and matching receipts\nA no-start and exact completed retry prove one debit', style='dotted') >> history
    history >> Edge(label='R1. Read settled attempts and count changes', style='dotted') >> count
    count >> Edge(label='R2. Saved usage and approved total', style='dotted') >> saved
    count >> Edge(label='R2. Same usage; approved total\nwhen applicable to the next stage', style='dotted') >> stage_limit
    Node('Legend: dotted arrow = runtime interaction or data flow.', nodeid='legend', shape='note')

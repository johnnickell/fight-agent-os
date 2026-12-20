"""Render the original Build's approved-commit-to-Review path."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Continue Review on an approved commit\nExisting implementation · a3b64c9a (full SHA in caption)\n'
    'Dotted arrows show runtime steps, not automatic dispatch',
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '16', 'pad': '0.22', 'ranksep': '0.58',
                'labelloc': 't'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '12', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'height': '0.5', 'labelloc': 'c', 'margin': '0.15'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '10', 'style': 'dotted'},
):
    operator = Node('Operator in Pi terminal\nApproves the complete change from A to B', nodeid='operator')
    reconcile = Node('Original Build · workflow-extension.ts / repair-owner.mjs\n'
                     'Match the current request, saved run and clean direct child', nodeid='reconcile')
    checkpoint = Node('Original Pi session history\nRecord A → B once; keep Engineer output at A', nodeid='checkpoint')
    admission = Node('Build stage admission · history.mjs / stages.mjs\n'
                     'Use saved B at preflight; recheck before binding each worker', nodeid='admission')
    review = Node('Fresh SDK sessions on B\nStandards Review + Spec Review', nodeid='review')
    hold = Node('Hold affected action\nPreserve Git and history; reconcile the mismatch', nodeid='hold')

    operator >> Edge(label='1. Compare approval with full diff') >> reconcile
    reconcile >> Edge(label='2. Save once, no repair') >> checkpoint
    checkpoint >> Edge(label='3. Coordinator requests Review\nSaved decision survives restart') >> admission
    admission >> Edge(label='4. Bind both workers to exact B') >> review
    reconcile >> Edge(label='Check fails') >> hold
    admission >> Edge(label='Candidate or prerequisite changed') >> hold
